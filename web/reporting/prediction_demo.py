"""Train and reload local demonstration models. Artifacts contain numeric JSON, never executable objects."""

import json
import math
import os
from pathlib import Path
import sys
import tempfile

ROOT = Path(__file__).resolve().parent
sys.path.insert(0, str(ROOT))

from prediction import CLASSIFIERS, FEATURES, evaluate, unique_object, validate
from prediction_demo_fixture import fixture

# v2 changes the cycle feature contract; an old artifact must not appear current.
VERSION = "assocmap.prediction.demo.v2"
ARTIFACT = ROOT.parent / "storage/app/private/prediction-demo.json"


def export_model(pipeline, holdout):
    vectorizer, scaler, estimator = [step for _, step in pipeline.steps]
    classifier = hasattr(estimator, "classes_")
    sample = holdout[0]
    expected = (estimator.classes_.tolist() == [0, 1] if classifier else True)
    if not expected:
        raise ValueError("Unexpected classification labels")
    return {
        "columns": vectorizer.get_feature_names_out().tolist(),
        "mean": scaler.mean_.tolist(), "scale": scaler.scale_.tolist(),
        "weights": estimator.coef_.reshape(-1).tolist(),
        "intercept": float(estimator.intercept_.reshape(-1)[0]) if classifier else float(estimator.intercept_),
        "sample": sample,
        "expected": float(pipeline.predict_proba([sample])[0, 1]) if classifier else max(0, float(pipeline.predict([sample])[0])),
    }


def reload_check(path):
    with path.open("rb") as stream:
        raw = stream.read(131073)
    if len(raw) > 131072:
        raise ValueError("Demo artifact too large")
    artifact = json.loads(raw, object_pairs_hook=unique_object)
    if artifact["version"] != VERSION or artifact["source"] != "synthetic" or artifact["models"].keys() != FEATURES.keys():
        raise ValueError("Invalid demo artifact")
    for name, entry in artifact["models"].items():
        model = entry["model"]
        tokens = {key if isinstance(value, (int, float)) else f"{key}={value}":
                  value if isinstance(value, (int, float)) else 1 for key, value in model["sample"].items()}
        score = model["intercept"] + sum(
            (tokens.get(column, 0) - mean) / scale * weight
            for column, mean, scale, weight in zip(model["columns"], model["mean"], model["scale"], model["weights"], strict=True)
        )
        if name in CLASSIFIERS:
            magnitude = math.exp(-abs(score))
            result = 1 / (1 + magnitude) if score >= 0 else magnitude / (1 + magnitude)
        else:
            result = max(0, score)
        if not math.isclose(result, model["expected"], rel_tol=1e-9, abs_tol=1e-9):
            raise ValueError("Demo model reload did not match holdout output")
    return artifact


def train(path):
    models = {}
    for name, rows in validate(fixture()).items():
        captured = []
        evaluation = evaluate(name, rows, lambda pipeline, holdout: captured.append(export_model(pipeline, holdout)))
        if evaluation["status"] != "evaluated_synthetic":
            raise ValueError("Demo evaluation unavailable")
        models[name] = {"evaluation": evaluation, "model": captured[0]}
    artifact = {"version": VERSION, "source": "synthetic", "models": models}
    temporary = None
    try:
        with tempfile.NamedTemporaryFile(mode="w", encoding="utf-8", dir=path.parent, delete=False) as stream:
            temporary = Path(stream.name)
            json.dump(artifact, stream, allow_nan=False)
        reload_check(temporary)
        os.replace(temporary, path)
    finally:
        if temporary is not None:
            temporary.unlink(missing_ok=True)


if __name__ == "__main__":
    try:
        if sys.argv[1:] == ["train"]:
            train(ARTIFACT)
        elif sys.argv[1:]:
            raise ValueError("Unexpected argument")
        artifact = reload_check(ARTIFACT)
        print(json.dumps({"version": VERSION, "source": "synthetic", "status": "reload_verified",
                          "models": {name: entry["evaluation"] for name, entry in artifact["models"].items()}}, allow_nan=False))
    except (OSError, ValueError, TypeError, KeyError, ZeroDivisionError):
        print("Synthetic model artifact unavailable or invalid.", file=sys.stderr)
        sys.exit(1)
