"""Evaluate candidate models on bounded, explicitly synthetic reporting rows."""

from datetime import date, timedelta
import json
import math
import sys


VERSION = "assocmap.preview.prediction.v2"
MAX_INPUT = 2 * 1024 * 1024
MAX_ROWS = 5000
MIN_TRAIN = 8
MIN_TEST = 4
# These conservative proposal values are review criteria, not evidence of model safety.
# They require domain-owner approval and prospective testing before any deployment.
PROPOSED_OPERATIONAL_GATE = {
    "min_train": 80,
    "min_test": 20,
    "min_per_class_train": 10,
    "min_per_class_test": 5,
    "regression_max_mae_ratio_to_baseline": 0.90,
    "classification_min_precision": 0.50,
    "classification_min_recall": 0.70,
    "classification_max_brier_ratio_to_baseline": 0.90,
}
CYCLE_FIELDS = {"commodity", "production_system", "stocked_count",
                "expected_kg", "culture_days"}
FEATURES = {
    "yield": CYCLE_FIELDS,
    "delay": CYCLE_FIELDS,
    "revenue": {"previous_gross"},
    "issues": {"category"},
}
CLASSIFIERS = {"delay", "issues"}


class EvaluationRangeError(ValueError):
    """A valid numeric value exceeds this preview model's supported range."""


def unique_object(pairs):
    result = dict(pairs)
    if len(result) != len(pairs):
        raise ValueError("Duplicate JSON key")
    return result


def strict_date(value):
    if not isinstance(value, str):
        raise ValueError("Expected an ISO date")
    result = date.fromisoformat(value)
    if result.isoformat() != value:
        raise ValueError("Expected an ISO date")
    return result


def number(value):
    if type(value) not in (int, float) or (isinstance(value, float) and not math.isfinite(value)) or value < 0:
        return False
    if value > 10**12:
        raise EvaluationRangeError("Value exceeds the evaluation range")
    return True


def text(value):
    return isinstance(value, str) and 0 < len(value.strip()) <= 100


def validate_features(name, features):
    if not isinstance(features, dict) or features.keys() != FEATURES[name]:
        raise ValueError("Unexpected feature columns")
    for key, value in features.items():
        if key in {"commodity", "production_system", "category"}:
            valid = text(value)
        elif key == "stocked_count":
            if type(value) is int and value > 10**12:
                raise EvaluationRangeError("Value exceeds the evaluation range")
            valid = type(value) is int and 0 < value <= 10**12
        elif key == "culture_days":
            valid = (type(value) is int and 0 < value <= 3660) or (name == "yield" and value is None)
        else:
            valid = number(value) or (key == "expected_kg" and value is None)
        if not valid:
            raise ValueError("Invalid feature value")


def validate(payload, with_exclusions=False):
    if not isinstance(payload, dict) or payload.keys() != {"version", "source", "rows"}:
        raise ValueError("Invalid prediction request")
    if payload["version"] != VERSION or payload["source"] != "synthetic":
        raise ValueError("Only synthetic preview evaluations are supported")
    datasets = payload["rows"]
    if not isinstance(datasets, dict) or datasets.keys() != FEATURES.keys():
        raise ValueError("Expected datasets for all four targets")
    count = 0
    accepted = {}
    exclusions = {}
    for name, rows in datasets.items():
        if not isinstance(rows, list):
            raise ValueError("Expected a list of rows")
        count += len(rows)
        if count > MAX_ROWS:
            raise ValueError("Too many prediction rows")
        seen = set()
        accepted[name] = []
        exclusions[name] = 0
        for row in rows:
            if not isinstance(row, dict) or row.keys() != {"id", "origin", "observed", "target", "features"}:
                raise ValueError("Invalid row fields")
            if not text(row["id"]) or row["id"] in seen:
                raise ValueError("Missing or duplicate observation ID")
            seen.add(row["id"])
            origin, observed = strict_date(row["origin"]), strict_date(row["observed"])
            if observed < origin:
                raise ValueError("Outcome predates the prediction origin")
            if name == "issues" and observed - origin < timedelta(days=14):
                raise ValueError("Issue outcome requires mature 14-day follow-up")
            if name == "revenue":
                month_end = (origin.replace(day=28) + timedelta(days=4)).replace(day=1)
                if origin.day != 1 or observed < month_end:
                    raise ValueError("Revenue outcome requires a completed month")
            try:
                target = row["target"]
                if name in CLASSIFIERS:
                    if type(target) is not int or target not in (0, 1):
                        raise ValueError("Classification target must be 0 or 1")
                elif not number(target):
                    raise ValueError("Regression target must be nonnegative and finite")
                validate_features(name, row["features"])
            except EvaluationRangeError:
                exclusions[name] += 1
                continue
            accepted[name].append(row)
    return (accepted, exclusions) if with_exclusions else accepted


def split_rows(rows):
    """Reserve the latest origins as a whole and purge labels learned too late."""
    ordered = sorted(rows, key=lambda row: (row["origin"], row["id"]))
    if not ordered:
        return [], [], None, 0
    holdout_size = min(len(ordered), max(MIN_TEST, math.ceil(len(ordered) * .25)))
    cutoff = ordered[-holdout_size]["origin"]
    train = [row for row in ordered if row["origin"] < cutoff and row["observed"] < cutoff]
    test = [row for row in ordered if row["origin"] >= cutoff]
    return train, test, cutoff, len(ordered) - len(train) - len(test)


def features_for(row):
    # Distinguish unavailable optional inputs from genuine numeric zero.
    return {key: ("unavailable" if value is None else value)
            for key, value in row["features"].items()}


def evaluate(name, rows, capture=None):
    train, test, cutoff, purged = split_rows(rows)
    result = {"eligible": len(rows), "train": len(train), "test": len(test),
              "cutoff": cutoff, "purged": purged,
              "operational_forecast_available": False,
              "operational_gate": "Not evaluated: synthetic data only",
              "proposed_operational_gate": PROPOSED_OPERATIONAL_GATE}
    if len(train) < MIN_TRAIN or len(test) < MIN_TEST:
        return result | {"status": "insufficient_history",
                         "reason": "Too few eligible observations in the chronological split."}
    classification = name in CLASSIFIERS
    y_train = [row["target"] for row in train]
    y_test = [row["target"] for row in test]
    if classification and (len(set(y_train)) != 2 or len(set(y_test)) != 2):
        return result | {"status": "insufficient_history",
                         "reason": "Both outcomes are required in training and holdout."}

    try:
        from sklearn import __version__ as sklearn_version
        from sklearn.dummy import DummyClassifier, DummyRegressor
        from sklearn.feature_extraction import DictVectorizer
        from sklearn.linear_model import LogisticRegression, Ridge
        from sklearn.metrics import (average_precision_score, brier_score_loss,
                                     mean_absolute_error, mean_squared_error,
                                     precision_score, recall_score)
        from sklearn.pipeline import make_pipeline
        from sklearn.preprocessing import StandardScaler
    except ImportError:
        return result | {"status": "runtime_unavailable",
                         "reason": "Scikit-learn runtime is unavailable."}

    train_inputs = [features_for(row) for row in train]
    test_inputs = [features_for(row) for row in test]
    if classification:
        baseline = DummyClassifier(strategy="prior")
        estimator = LogisticRegression(max_iter=1000, random_state=0)
    else:
        baseline = DummyRegressor(strategy="median")
        estimator = Ridge()
    candidate = make_pipeline(DictVectorizer(sparse=False), StandardScaler(), estimator)
    baseline.fit([[0]] * len(train), y_train)
    candidate.fit(train_inputs, y_train)

    def classifier_metrics(probabilities):
        predicted = probabilities >= .5
        return {"average_precision": float(average_precision_score(y_test, probabilities)),
                "brier": float(brier_score_loss(y_test, probabilities)),
                "precision": float(precision_score(y_test, predicted, zero_division=0)),
                "recall": float(recall_score(y_test, predicted, zero_division=0))}

    def regression_metrics(predicted):
        return {"mae": float(mean_absolute_error(y_test, predicted)),
                "rmse": math.sqrt(mean_squared_error(y_test, predicted)),
                "bias": sum(float(estimate) - actual for estimate, actual in zip(predicted, y_test)) / len(y_test)}

    dummy_inputs = [[0]] * len(test)
    if classification:
        baseline_result = classifier_metrics(baseline.predict_proba(dummy_inputs)[:, 1])
        candidate_result = classifier_metrics(candidate.predict_proba(test_inputs)[:, 1])
    else:
        estimates = [row["features"]["previous_gross"] for row in test] if name == "revenue" else baseline.predict(dummy_inputs)
        baseline_result = regression_metrics(estimates)
        candidate_result = regression_metrics(candidate.predict(test_inputs).clip(min=0))

    if capture is not None:
        capture(candidate, test_inputs)

    return result | {"status": "evaluated_synthetic", "sklearn_version": sklearn_version,
                     "baseline": baseline_result, "candidate": candidate_result}


def main():
    try:
        raw = sys.stdin.buffer.read(MAX_INPUT + 1)
        if len(raw) > MAX_INPUT:
            raise ValueError("Input limit exceeded")
        datasets, exclusions = validate(json.loads(raw, object_pairs_hook=unique_object), with_exclusions=True)
        models = {name: evaluate(name, rows) | {
            "excluded_out_of_range": exclusions[name],
            "exclusion_reason": "Numeric value exceeds the preview model limit of 1,000,000,000,000" if exclusions[name] else None,
        } for name, rows in datasets.items()}
        print(json.dumps({"version": VERSION, "source": "synthetic", "models": models},
                         allow_nan=False))
        return 0
    except Exception:
        # Keep raw rows and exception details out of subprocess diagnostics.
        print("Synthetic predictive evaluation failed.", file=sys.stderr)
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
