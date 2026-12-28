from copy import deepcopy
import importlib.util
import json
from pathlib import Path
from tempfile import TemporaryDirectory
import unittest

from prediction import evaluate, split_rows, validate
from prediction_demo_fixture import fixture
from prediction_demo import reload_check, train


class PredictionFrameworkTest(unittest.TestCase):
    @unittest.skipUnless(importlib.util.find_spec("sklearn"), "Scikit-learn unavailable")
    def test_saved_synthetic_models_reload_and_reject_invalid_artifacts(self):
        with TemporaryDirectory() as directory:
            path = Path(directory) / "demo.json"
            train(path)
            artifact = reload_check(path)
            self.assertEqual(set(artifact["models"]), {"yield", "delay", "revenue", "issues"})
            artifact["source"] = "operational"
            path.write_text(json.dumps(artifact), encoding="utf-8")
            with self.assertRaises(ValueError):
                reload_check(path)

    def test_split_groups_same_origin_and_purges_lookahead_labels(self):
        rows = fixture()["rows"]["yield"]
        rows[-6]["origin"] = rows[-5]["origin"]
        rows[-6]["observed"] = rows[-5]["observed"]
        rows[-7]["observed"] = rows[-5]["origin"]
        train, test, cutoff, purged = split_rows(rows)
        self.assertEqual(len(test), 6)
        self.assertEqual(purged, 1)
        self.assertTrue(all(row["observed"] < cutoff for row in train))
        self.assertTrue(all(row["origin"] >= cutoff for row in test))

    def test_rejects_leakage_features_duplicates_and_unmature_labels(self):
        payload = fixture()
        self.assertEqual(len(validate(payload)["yield"]), 20)
        cases = []
        leaked = deepcopy(payload)
        leaked["rows"]["yield"][0]["features"]["harvested_kg"] = 999
        cases.append(leaked)
        duplicate = deepcopy(payload)
        duplicate["rows"]["delay"].append(duplicate["rows"]["delay"][0])
        cases.append(duplicate)
        premature = deepcopy(payload)
        premature["rows"]["issues"][0]["observed"] = "2024-01-13"
        cases.append(premature)
        operational = deepcopy(payload)
        operational["source"] = "real"
        cases.append(operational)
        for case in cases:
            with self.assertRaises(ValueError):
                validate(case)

    def test_large_finite_rows_are_excluded_per_model_but_nonfinite_values_are_rejected(self):
        payload = fixture()
        payload['rows']['yield'][0]['target'] = 10**13
        payload['rows']['revenue'][0]['features']['previous_gross'] = 10**13
        rows, excluded = validate(payload, with_exclusions=True)
        self.assertEqual(excluded, {'yield': 1, 'delay': 0, 'revenue': 1, 'issues': 0})
        self.assertEqual(len(rows['yield']), 19)
        self.assertEqual(len(rows['delay']), 20)
        large_count = fixture()
        large_count['rows']['delay'][0]['features']['stocked_count'] = 10**13
        rows, excluded = validate(large_count, with_exclusions=True)
        self.assertEqual(excluded['delay'], 1)
        self.assertEqual(len(rows['issues']), 20)
        for value in (float('inf'), float('nan'), -1):
            bad = fixture()
            bad['rows']['yield'][0]['target'] = value
            with self.assertRaises(ValueError):
                validate(bad, with_exclusions=True)

    def test_small_or_single_class_history_returns_readiness_only(self):
        rows = fixture()["rows"]["delay"]
        self.assertEqual(evaluate("delay", rows[:3])["status"], "insufficient_history")
        for row in rows:
            row["target"] = 0
        result = evaluate("delay", rows)
        self.assertEqual(result["status"], "insufficient_history")
        self.assertNotIn("candidate", result)

    @unittest.skipUnless(importlib.util.find_spec("sklearn"), "Scikit-learn unavailable")
    def test_all_four_models_evaluate_synthetic_holdout(self):
        for name, rows in validate(fixture()).items():
            with self.subTest(target=name):
                result = evaluate(name, rows)
                self.assertEqual(result["status"], "evaluated_synthetic")
                self.assertFalse(result["operational_forecast_available"])
                self.assertEqual(result["operational_gate"], "Not evaluated: synthetic data only")
                self.assertEqual(result["test"], 5)
                self.assertEqual(result["candidate"].keys(), result["baseline"].keys())
                if name == "revenue":
                    self.assertEqual(result["baseline"]["mae"], 100)
