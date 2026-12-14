import json
import random
import socket
import tempfile
import threading
import time
import unittest
from contextlib import contextmanager
from pathlib import Path
from typing import Any, Iterator
from urllib.error import HTTPError
from urllib.request import Request, urlopen

import joblib
import numpy as np
import pandas as pd
import uvicorn
from sklearn.ensemble import RandomForestClassifier
from sklearn.model_selection import train_test_split

from main import create_app
from model_service import classify
from schemas import FEATURE_NAMES


@contextmanager
def running_server(model_directory: Path) -> Iterator[str]:
    connection = socket.socket()
    connection.bind(("127.0.0.1", 0))
    server = uvicorn.Server(
        uvicorn.Config(create_app(model_directory), log_level="error", lifespan="off")
    )
    thread = threading.Thread(target=server.run, kwargs={"sockets": [connection]}, daemon=True)
    thread.start()
    try:
        deadline = time.monotonic() + 15
        while not server.started:
            if not thread.is_alive() or time.monotonic() >= deadline:
                raise RuntimeError("Server pengujian gagal dimulai.")
            time.sleep(0.01)
        yield f"http://127.0.0.1:{connection.getsockname()[1]}"
    finally:
        server.should_exit = True
        thread.join(timeout=15)
        connection.close()


def request_json(base_url: str, path: str, payload: dict[str, Any] | None = None) -> tuple[int, dict[str, Any]]:
    request = Request(
        base_url + path,
        data=json.dumps(payload).encode() if payload is not None else None,
        headers={"Content-Type": "application/json"},
    )
    try:
        with urlopen(request, timeout=30) as response:
            return response.status, json.load(response)
    except HTTPError as error:
        return error.code, json.load(error)


def historical_data() -> list[dict[str, Any]]:
    generator = random.Random(20261107)
    data = []
    for index in range(200):
        ability = generator.uniform(64, 98)
        features = {
            feature: round(max(0, min(100, ability + generator.uniform(-12, 12))), 2)
            for feature in FEATURE_NAMES
        }
        passed = features["persen_kehadiran"] >= 80 and min(list(features.values())[1:]) >= 70
        if index % 13 == 0:
            passed = not passed
        data.append({"id": index + 1, **features, "status": "Lulus" if passed else "Tidak Lulus"})
    return data


def without_label(rows: list[dict[str, Any]]) -> list[dict[str, Any]]:
    return [{key: value for key, value in row.items() if key != "status"} for row in rows]


def class_metrics(tp: int, fp: int, fn: int) -> dict[str, float]:
    return {
        "presisi": round(100 * tp / (tp + fp), 2) if tp + fp else 0.0,
        "recall": round(100 * tp / (tp + fn), 2) if tp + fn else 0.0,
        "f1": round(200 * tp / (2 * tp + fp + fn), 2) if tp + fp + fn else 0.0,
    }


class RandomForestApiTest(unittest.TestCase):
    def test_training_split_metrics_baseline_and_repeatability(self) -> None:
        data = historical_data()
        with tempfile.TemporaryDirectory() as directory:
            models = Path(directory) / "models"
            with running_server(models) as base_url:
                self.assertFalse(request_json(base_url, "/health")[1]["berkas_model_tersedia"])
                status, trained = request_json(base_url, "/api/train", {"data": data})
                self.assertEqual(status, 200, trained)
                self.assertTrue(request_json(base_url, "/health")[1]["berkas_model_tersedia"])
                repeated = request_json(base_url, "/api/train", {"data": data})[1]

            self.assertRegex(trained["lokasi_berkas"], r"^models/rf_model_\d{8}_\d{6}_\d{6}\.pkl$")
            self.assertNotEqual(trained.pop("lokasi_berkas"), repeated.pop("lokasi_berkas"))
            self.assertEqual(trained, repeated)
            self.assertEqual(list(models.glob("*.tmp")), [])
            self.assertEqual(trained["parameter"], {
                "n_estimators": 100, "max_depth": None, "criterion": "gini", "test_size": 0.2,
                "random_state": 42, "max_features": "sqrt", "bootstrap": True,
            })

            frame = pd.DataFrame(data)
            labels = frame["status"].map({"Tidak Lulus": 0, "Lulus": 1})
            x_train, x_test, y_train, y_test = train_test_split(
                frame.loc[:, list(FEATURE_NAMES)], labels, stratify=labels, test_size=0.2, random_state=42
            )
            reference = RandomForestClassifier(n_estimators=100, random_state=42).fit(x_train, y_train)
            predicted = reference.predict(x_test)
            self.assertEqual((trained["jumlah_data_latih"], trained["jumlah_data_uji"]), (160, 40))
            tested = {row["id"]: row for row in trained["data_model"] if row["bagian"] == "uji"}
            self.assertEqual(set(tested), {int(frame.at[index, "id"]) for index in x_test.index})
            self.assertEqual(
                [tested[int(frame.at[index, "id"])]["hasil_uji"] for index in x_test.index],
                ["Lulus" if label == 1 else "Tidak Lulus" for label in predicted],
            )
            trained_rows = [row for row in trained["data_model"] if row["bagian"] == "latih"]
            self.assertEqual(len(trained_rows), 160)
            self.assertTrue(all(row["hasil_uji"] is None and row["peluang_lulus"] is None for row in trained_rows))

            pairs = list(zip(y_test, predicted))
            tp = sum(actual == 0 and result == 0 for actual, result in pairs)
            tn = sum(actual == 1 and result == 1 for actual, result in pairs)
            fp = sum(actual == 1 and result == 0 for actual, result in pairs)
            fn = sum(actual == 0 and result == 1 for actual, result in pairs)
            self.assertGreater(min(tp, tn, fp + fn), 0)
            self.assertEqual(trained["matriks"], {"TP": tp, "TN": tn, "FP": fp, "FN": fn})
            self.assertEqual(trained["akurasi"], round(100 * (tp + tn) / 40, 2))
            self.assertEqual(trained["metrik_kelas"], {
                "Tidak Lulus": class_metrics(tp, fp, fn), "Lulus": class_metrics(tn, fn, fp),
            })
            failed = int((y_test == 0).sum())
            self.assertEqual(trained["pembanding"], {
                "kelas": "Tidak Lulus", "akurasi": round(100 * failed / 40, 2),
                "matriks": {"TP": failed, "TN": 0, "FP": 40 - failed, "FN": 0},
                "metrik_kelas": {"Tidak Lulus": class_metrics(failed, 40 - failed, 0), "Lulus": class_metrics(0, 0, 40 - failed)},
            })
            np.testing.assert_allclose(list(trained["pengaruh_atribut"].values()), reference.feature_importances_)

    def test_tree_average_and_paths_explain_every_test_participant(self) -> None:
        data = historical_data()
        with tempfile.TemporaryDirectory() as directory:
            models = Path(directory) / "models"
            with running_server(models) as base_url:
                trained = request_json(base_url, "/api/train", {"data": data})[1]
                tested = {row["id"]: row for row in trained["data_model"] if row["bagian"] == "uji"}
                rows = without_label([row for row in data if row["id"] in tested])
                status, result = request_json(base_url, "/api/predict", {"lokasi_berkas": trained["lokasi_berkas"], "data": rows})
            self.assertEqual(status, 200, result)
            self.assertEqual([row["id"] for row in result["hasil"]], [row["id"] for row in rows])
            model = joblib.load(models / Path(trained["lokasi_berkas"]).name)
            matrix = pd.DataFrame(rows, columns=list(FEATURE_NAMES))
            leaves = model.apply(matrix)
            probabilities = model.predict_proba(matrix)[:, 1]
            for position, (source, row) in enumerate(zip(rows, result["hasil"])):
                trees = row["rincian_pohon"]
                self.assertEqual([tree["nomor"] for tree in trees], list(range(1, 101)))
                average = sum(tree["peluang_lulus"] for tree in trees) / 100
                self.assertAlmostEqual(average, row["peluang_lulus"], delta=1e-6)
                self.assertAlmostEqual(average, probabilities[position], delta=1e-6)
                self.assertEqual(row["status"], "Lulus" if average > 0.5 else "Tidak Lulus")
                self.assertEqual(row["status"], tested[row["id"]]["hasil_uji"])
                self.assertEqual(row["peluang_lulus"], tested[row["id"]]["peluang_lulus"])
                for number, tree in enumerate(trees):
                    reference = model.estimators_[number].tree_
                    node = 0
                    for step in tree["jalur"]:
                        self.assertEqual(step["atribut"], FEATURE_NAMES[reference.feature[node]])
                        self.assertEqual(step["batas"], float(reference.threshold[node]))
                        self.assertEqual(step["nilai"], source[step["atribut"]])
                        self.assertEqual(step["jumlah_data"], step["jumlah_lulus"] + step["jumlah_tidak_lulus"])
                        share = step["jumlah_lulus"] / step["jumlah_data"]
                        self.assertAlmostEqual(step["gini"], 1 - share**2 - (1 - share) ** 2, places=9)
                        node = reference.children_left[node] if step["arah"] == "kiri" else reference.children_right[node]
                    self.assertEqual(node, leaves[position, number])
                    leaf = tree["daun"]
                    self.assertAlmostEqual(tree["peluang_lulus"], leaf["jumlah_lulus"] / leaf["jumlah_data"], places=9)

    def test_tie_is_classified_as_not_passing(self) -> None:
        self.assertEqual(classify(0.5), "Tidak Lulus")
        self.assertEqual(classify(0.500001), "Lulus")
        self.assertEqual(classify(0.499999), "Tidak Lulus")

    def test_invalid_training_and_prediction_payloads_return_422_without_saving_models(self) -> None:
        data = historical_data()
        good = {"id": 1, **{feature: 80 for feature in FEATURE_NAMES}}
        invalid_training = [
            {"data": []},
            {"data": [{**row, "status": "Lulus"} for row in data]},
            {"data": [{**row, "status": "Lulus" if index == 0 else "Tidak Lulus"} for index, row in enumerate(data)]},
            {"data": [{**data[0], "status": "Belum Ditentukan"}, *data[1:]]},
            {"data": [{**data[0], "nilai_keaktifan": None}, *data[1:]]},
            {"data": [{**data[0], "id": 2}, *data[1:]]},
            {"data": without_label(data)},
            {"data": data, "n_estimators": 0},
            {"data": data, "n_estimators": True},
            {"data": data, "max_depth": -1},
            {"data": data, "criterion": "log_loss"},
            {"data": data, "test_size": 0},
            {"data": data, "test_size": 1},
            {"data": data, "test_size": 0.001},
            {"data": data, "random_state": -1},
            {"data": data, "random_state": 4294967296},
        ]
        path = {"lokasi_berkas": "models/rf_model_1.pkl"}
        invalid_prediction = [
            {**path, "data": []},
            {"data": [good]},
            {**path, "data": [{**good, "persen_kehadiran": -1}]},
            {**path, "data": [{**good, "nilai_hukum_acara": 101}]},
            {**path, "data": [{**good, "nilai_kode_etik": None}]},
            {**path, "data": [{**good, "nilai_kode_etik": "NaN"}]},
            {**path, "data": [{**good, "nilai_kode_etik": float("nan")}]},
            {**path, "data": [{**good, "nilai_simulasi_upa": "Infinity"}]},
            {**path, "data": [{**good, "nilai_keaktifan": True}]},
            {**path, "data": [{key: value for key, value in good.items() if key != "nilai_tugas_praktik"}]},
            {**path, "data": [{key: value for key, value in good.items() if key != "id"}]},
        ]
        with tempfile.TemporaryDirectory() as directory:
            models = Path(directory) / "models"
            with running_server(models) as base_url:
                for endpoint, cases in (("/api/train", invalid_training), ("/api/predict", invalid_prediction)):
                    for number, payload in enumerate(cases):
                        with self.subTest(endpoint=endpoint, case=number):
                            status, result = request_json(base_url, endpoint, payload)
                            self.assertEqual(status, 422, result)
                            self.assertIn("pesan", result["detail"][0])
                self.assertFalse(models.exists())

    def test_missing_unsafe_and_corrupt_models_return_actionable_errors(self) -> None:
        good = {"id": 1, **{feature: 80 for feature in FEATURE_NAMES}}
        with tempfile.TemporaryDirectory() as directory:
            models = Path(directory) / "models"
            models.mkdir()
            corrupt = models / "rf_model_20261107_120000_000001.pkl"
            corrupt.write_bytes(b"model tidak valid")
            outside = Path(directory) / corrupt.name
            outside.write_bytes(b"model tidak valid")
            with running_server(models) as base_url:
                for path, expected in (
                    ("models/rf_model_missing.pkl", 404), ("../outside.pkl", 400), ("models/model.txt", 400),
                    ("models/rf_model_\x00.pkl", 400), (str(Path(directory) / "outside.pkl"), 400),
                    (str(outside), 400), (f"../{outside.name}", 400),
                ):
                    with self.subTest(path=path):
                        self.assertEqual(request_json(base_url, "/api/predict", {"lokasi_berkas": path, "data": [good]})[0], expected)
                with self.assertLogs("model_service", level="ERROR"):
                    self.assertEqual(request_json(base_url, "/api/predict", {"lokasi_berkas": f"models/{corrupt.name}", "data": [good]})[0], 503)
                    status, health = request_json(base_url, "/health")
                self.assertEqual(status, 200)
                self.assertEqual(health["status"], "degraded")
                self.assertFalse(health["berkas_model_tersedia"])

    def test_metrics_remain_defined_when_one_class_is_never_predicted(self) -> None:
        # Semua nilai sama sehingga daun pohon berisi dua kelas.
        features = {feature: 70 for feature in FEATURE_NAMES}
        data = [{"id": index + 1, **features, "status": "Lulus" if index < 80 else "Tidak Lulus"} for index in range(100)]
        with tempfile.TemporaryDirectory() as directory:
            with running_server(Path(directory) / "models") as base_url:
                status, trained = request_json(base_url, "/api/train", {"data": data})
                self.assertEqual(status, 200, trained)
                result = request_json(base_url, "/api/predict", {"lokasi_berkas": trained["lokasi_berkas"], "data": [{"id": 1, **features}]})[1]["hasil"][0]
        self.assertEqual(trained["akurasi"], 80.0)
        self.assertEqual(trained["matriks"], {"TP": 0, "TN": 16, "FP": 0, "FN": 4})
        self.assertEqual(trained["metrik_kelas"]["Tidak Lulus"], {"presisi": 0.0, "recall": 0.0, "f1": 0.0})
        self.assertEqual(trained["pembanding"]["kelas"], "Lulus")
        chances = [tree["peluang_lulus"] for tree in result["rincian_pohon"]]
        self.assertTrue(any(0 < chance < 1 for chance in chances))
        self.assertAlmostEqual(sum(chances) / 100, result["peluang_lulus"], delta=1e-6)


if __name__ == "__main__":
    unittest.main(verbosity=2)
