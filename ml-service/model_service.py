import logging
from datetime import datetime, timezone
from pathlib import Path
from tempfile import NamedTemporaryFile
from typing import Any

import joblib
import numpy as np
import pandas as pd
from fastapi import HTTPException
from sklearn.ensemble import RandomForestClassifier
from sklearn.metrics import (
    accuracy_score,
    confusion_matrix,
    precision_recall_fscore_support,
)
from sklearn.model_selection import train_test_split
from sklearn.utils.validation import check_is_fitted

from schemas import (
    FEATURE_NAMES,
    Baseline,
    ClassMetrics,
    ConfusionMatrix,
    DatasetRow,
    DecisionStep,
    HealthResponse,
    ParticipantResult,
    PredictRequest,
    PredictResponse,
    TrainRequest,
    TrainResponse,
    TreeDetail,
    TreeNode,
)

logger = logging.getLogger(__name__)


PASS, FAIL = "Lulus", "Tidak Lulus"


def classify(pass_probability: float) -> str:
    """Peluang tepat 50% menjadi Tidak Lulus."""
    return PASS if pass_probability > 0.5 else FAIL


def evaluate(actual: pd.Series, predicted: np.ndarray) -> dict[str, Any]:
    tp, fn, fp, tn = confusion_matrix(actual, predicted, labels=[0, 1]).ravel()
    metrics = {}
    for name, label in ((FAIL, 0), (PASS, 1)):
        precision, recall, f1, _ = precision_recall_fscore_support(
            actual, predicted, labels=[label], average=None, zero_division=0
        )
        metrics[name] = ClassMetrics(
            presisi=round(float(precision[0]) * 100, 2),
            recall=round(float(recall[0]) * 100, 2),
            f1=round(float(f1[0]) * 100, 2),
        )
    return {
        "akurasi": round(float(accuracy_score(actual, predicted)) * 100, 2),
        "matriks": ConfusionMatrix(TP=int(tp), TN=int(tn), FP=int(fp), FN=int(fn)),
        "metrik_kelas": metrics,
    }


def tree_details(model: RandomForestClassifier, features: pd.DataFrame) -> list[list[TreeDetail]]:
    """Jalur setiap peserta pada setiap pohon, dari akar sampai daun."""
    values = features.to_numpy(dtype=np.float64)
    # scikit-learn membandingkan nilai float32 dengan batas pemisah.
    compared = values.astype(np.float32)
    details: list[list[TreeDetail]] = [[] for _ in values]
    for number, estimator in enumerate(model.estimators_, start=1):
        tree = estimator.tree_

        def describe(node: int) -> dict[str, Any]:
            total = float(tree.weighted_n_node_samples[node])
            counts = np.rint(tree.value[node][0] * total).astype(int)
            return {
                "gini": float(tree.impurity[node]),
                "jumlah_data": int(round(total)),
                "jumlah_lulus": int(counts[1]),
                "jumlah_tidak_lulus": int(counts[0]),
            }

        for row, detail in enumerate(details):
            node, path = 0, []
            while tree.children_left[node] != -1:
                feature = int(tree.feature[node])
                left = compared[row, feature] <= tree.threshold[node]
                path.append(
                    DecisionStep(
                        atribut=FEATURE_NAMES[feature],
                        batas=float(tree.threshold[node]),
                        nilai=float(values[row, feature]),
                        arah="kiri" if left else "kanan",
                        **describe(node),
                    )
                )
                node = int(tree.children_left[node] if left else tree.children_right[node])
            probability = float(tree.value[node][0][1])
            detail.append(
                TreeDetail(
                    nomor=number,
                    peluang_lulus=probability,
                    kelas=classify(probability),
                    jalur=path,
                    daun=TreeNode(**describe(node)),
                )
            )
    return details


class ModelService:
    def __init__(self, model_directory: Path) -> None:
        self.model_directory = model_directory.resolve()

    def train(self, payload: TrainRequest) -> TrainResponse:
        frame = pd.DataFrame([row.model_dump() for row in payload.data])
        features = frame.loc[:, list(FEATURE_NAMES)]
        labels = frame["status"].map({FAIL: 0, PASS: 1})
        train_features, test_features, train_labels, test_labels = train_test_split(
            features,
            labels,
            test_size=payload.test_size,
            random_state=payload.random_state,
            stratify=labels,
        )
        if train_labels.nunique() != 2 or test_labels.nunique() != 2:
            raise HTTPException(
                status_code=422,
                detail="Pembagian stratified harus menyisakan kedua kelas pada data latih "
                "dan data uji. Tambahkan data kelas minoritas atau sesuaikan test_size.",
            )

        model = RandomForestClassifier(
            n_estimators=payload.n_estimators,
            max_depth=payload.max_depth,
            criterion=payload.criterion,
            random_state=payload.random_state,
        )
        model.fit(train_features, train_labels)
        probabilities = np.round(model.predict_proba(test_features)[:, 1], 6)
        predicted_labels = (probabilities > 0.5).astype(int)
        majority = int(train_labels.value_counts().sort_index().idxmax())
        tested = {
            int(frame.at[index, "id"]): float(probability)
            for index, probability in zip(test_features.index, probabilities)
        }

        return TrainResponse(
            lokasi_berkas=self.save_model(model),
            parameter={
                **payload.model_dump(exclude={"data"}),
                "max_features": "sqrt",
                "bootstrap": True,
            },
            jumlah_data_latih=len(train_features),
            jumlah_data_uji=len(test_features),
            **evaluate(test_labels, predicted_labels),
            pembanding=Baseline(
                kelas=PASS if majority == 1 else FAIL,
                **evaluate(test_labels, np.full(len(test_labels), majority)),
            ),
            pengaruh_atribut={
                feature: float(importance)
                for feature, importance in zip(FEATURE_NAMES, model.feature_importances_)
            },
            data_model=[
                DatasetRow(
                    id=row.id,
                    bagian="uji" if row.id in tested else "latih",
                    hasil_uji=classify(tested[row.id]) if row.id in tested else None,
                    peluang_lulus=tested.get(row.id),
                )
                for row in payload.data
            ],
        )

    def save_model(self, model: RandomForestClassifier) -> str:
        temporary_path = None
        try:
            self.model_directory.mkdir(parents=True, exist_ok=True)
            timestamp = datetime.now(timezone.utc).strftime("%Y%m%d_%H%M%S_%f")
            model_path = self.model_directory / f"rf_model_{timestamp}.pkl"
            with NamedTemporaryFile(dir=self.model_directory, suffix=".tmp", delete=False) as temporary:
                temporary_path = Path(temporary.name)
            joblib.dump(model, temporary_path)
            temporary_path.replace(model_path)
        except OSError as error:
            logger.exception("Gagal menyimpan model Random Forest.")
            raise HTTPException(status_code=500, detail="Model gagal disimpan pada penyimpanan layanan.") from error
        finally:
            if temporary_path is not None:
                temporary_path.unlink(missing_ok=True)
        return self.public_path(model_path)

    def public_path(self, model_path: Path) -> str:
        return f"models/{model_path.name}"

    def resolve_model_path(self, requested_path: str) -> Path:
        candidate = Path(requested_path)
        if not candidate.is_absolute():
            if candidate.parent not in (Path("."), Path("models")):
                raise HTTPException(status_code=400, detail="Lokasi berkas model harus berada di folder models layanan.")
            candidate = self.model_directory / candidate.name

        try:
            candidate = candidate.resolve()
        except (OSError, ValueError, RuntimeError) as error:
            raise HTTPException(status_code=400, detail="Path berkas model tidak valid.") from error
        if (
            candidate.parent != self.model_directory
            or candidate.suffix != ".pkl"
            or not candidate.name.startswith("rf_model_")
        ):
            raise HTTPException(status_code=400, detail="Path model harus berupa berkas rf_model_*.pkl di folder models layanan.")
        if not candidate.is_file():
            raise HTTPException(status_code=404, detail="Berkas model yang diminta tidak ditemukan.")
        return candidate

    def load_model(self, requested_path: str) -> tuple[RandomForestClassifier, Path]:
        model_path = self.resolve_model_path(requested_path)
        try:
            model = joblib.load(model_path)
            if not isinstance(model, RandomForestClassifier):
                raise ValueError("Jenis model bukan Random Forest.")
            check_is_fitted(model)
            if list(model.feature_names_in_) != list(FEATURE_NAMES) or list(model.classes_) != [0, 1]:
                raise ValueError("Atribut atau kelas model tidak sesuai kontrak layanan.")
        except Exception as error:
            logger.exception("Model Random Forest tidak dapat dimuat.")
            raise HTTPException(status_code=503, detail="Berkas model rusak atau tidak sesuai. Latih ulang model.") from error
        return model, model_path

    def predict(self, payload: PredictRequest) -> PredictResponse:
        model, model_path = self.load_model(payload.lokasi_berkas)
        features = pd.DataFrame([row.model_dump() for row in payload.data], columns=list(FEATURE_NAMES))
        probabilities = np.round(model.predict_proba(features)[:, 1], 6)
        return PredictResponse(
            lokasi_berkas=self.public_path(model_path),
            hasil=[
                ParticipantResult(
                    id=row.id,
                    status=classify(float(probability)),
                    peluang_lulus=float(probability),
                    rincian_pohon=trees,
                )
                for row, probability, trees in zip(payload.data, probabilities, tree_details(model, features))
            ],
        )

    def health(self) -> HealthResponse:
        candidates = sorted(self.model_directory.glob("rf_model_*.pkl"))
        if not candidates:
            return HealthResponse(status="ok", berkas_model_tersedia=False, pesan="Layanan siap. Belum ada model yang dilatih.")
        try:
            self.load_model(candidates[-1].name)
        except HTTPException as error:
            return HealthResponse(status="degraded", berkas_model_tersedia=False, pesan=str(error.detail))
        return HealthResponse(status="ok", berkas_model_tersedia=True, pesan="Layanan siap digunakan.")
