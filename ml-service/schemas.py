from collections import Counter
from math import ceil
from typing import Annotated, Any, Literal

from pydantic import BaseModel, ConfigDict, Field, field_validator, model_validator

FEATURE_NAMES = (
    "persen_kehadiran",
    "nilai_kode_etik",
    "nilai_hukum_acara",
    "nilai_tugas_praktik",
    "nilai_keaktifan",
    "nilai_simulasi_upa",
)

Score = Annotated[float, Field(ge=0, le=100, allow_inf_nan=False)]


class ParticipantFeatures(BaseModel):
    model_config = ConfigDict(extra="forbid")

    persen_kehadiran: Score
    nilai_kode_etik: Score
    nilai_hukum_acara: Score
    nilai_tugas_praktik: Score
    nilai_keaktifan: Score
    nilai_simulasi_upa: Score

    @field_validator(*FEATURE_NAMES, mode="before")
    @classmethod
    def reject_boolean_scores(cls, value: Any) -> Any:
        if isinstance(value, bool):
            raise ValueError("Nilai fitur harus berupa angka, bukan boolean.")
        return value


class IdentifiedParticipant(ParticipantFeatures):
    # Hanya untuk mencocokkan jawaban dengan peserta; tidak pernah menjadi masukan model.
    id: int = Field(gt=0, strict=True)


class HistoricalParticipant(IdentifiedParticipant):
    status: Literal["Lulus", "Tidak Lulus"]


class TrainRequest(BaseModel):
    model_config = ConfigDict(extra="forbid")

    data: list[HistoricalParticipant] = Field(min_length=4)
    n_estimators: int = Field(default=100, gt=0, strict=True)
    max_depth: int | None = Field(default=None, gt=0, strict=True)
    criterion: Literal["gini"] = "gini"
    test_size: float = Field(default=0.2, gt=0, lt=1, strict=True)
    random_state: int = Field(default=42, ge=0, le=4294967295, strict=True)

    @model_validator(mode="after")
    def validate_stratified_split(self) -> "TrainRequest":
        counts = Counter(row.status for row in self.data)
        if len(counts) != 2:
            raise ValueError("Data latihan harus memuat kelas Lulus dan Tidak Lulus.")
        if min(counts.values()) < 2:
            raise ValueError("Setiap kelas harus memiliki sedikitnya dua peserta.")

        if len({row.id for row in self.data}) != len(self.data):
            raise ValueError("Setiap peserta hanya boleh muncul satu kali.")

        test_count = ceil(len(self.data) * self.test_size)
        if min(test_count, len(self.data) - test_count) < 2:
            raise ValueError(
                "Ukuran data latih dan data uji masing-masing harus sedikitnya dua "
                "agar kedua kelas dapat dibagi secara stratified."
            )
        return self


class PredictRequest(BaseModel):
    model_config = ConfigDict(extra="forbid")

    lokasi_berkas: str = Field(min_length=1)
    data: list[IdentifiedParticipant] = Field(min_length=1)


class ConfusionMatrix(BaseModel):
    """Kelas yang dicari adalah Tidak Lulus."""

    TP: int
    TN: int
    FP: int
    FN: int


class ClassMetrics(BaseModel):
    presisi: float
    recall: float
    f1: float


class Evaluation(BaseModel):
    akurasi: float
    matriks: ConfusionMatrix
    metrik_kelas: dict[Literal["Tidak Lulus", "Lulus"], ClassMetrics]


class Baseline(Evaluation):
    kelas: Literal["Lulus", "Tidak Lulus"]


class DatasetRow(BaseModel):
    id: int
    bagian: Literal["latih", "uji"]
    hasil_uji: Literal["Lulus", "Tidak Lulus"] | None
    peluang_lulus: float | None


class TrainResponse(Evaluation):
    lokasi_berkas: str
    parameter: dict[str, Any]
    jumlah_data_latih: int
    jumlah_data_uji: int
    pembanding: Baseline
    pengaruh_atribut: dict[str, float]
    data_model: list[DatasetRow]


class TreeNode(BaseModel):
    """Simpul pohon: jumlah data dihitung dari sampel bootstrap pohon tersebut."""

    gini: float
    jumlah_data: int
    jumlah_lulus: int
    jumlah_tidak_lulus: int


class DecisionStep(TreeNode):
    atribut: str
    batas: float
    nilai: float
    arah: Literal["kiri", "kanan"]


class TreeDetail(BaseModel):
    nomor: int
    peluang_lulus: float
    kelas: Literal["Lulus", "Tidak Lulus"]
    jalur: list[DecisionStep]
    daun: TreeNode


class ParticipantResult(BaseModel):
    id: int
    status: Literal["Lulus", "Tidak Lulus"]
    peluang_lulus: float
    rincian_pohon: list[TreeDetail]


class PredictResponse(BaseModel):
    lokasi_berkas: str
    hasil: list[ParticipantResult]


class HealthResponse(BaseModel):
    status: Literal["ok", "degraded"]
    layanan: str = "SIPKPA Klasifikasi"
    berkas_model_tersedia: bool
    pesan: str
