from fastapi import FastAPI
from pydantic import BaseModel
import joblib
import numpy as np
from pathlib import Path

app = FastAPI()

BASE_DIR = Path(__file__).resolve().parent
MODEL_PATH = BASE_DIR / "model_vi.pkl"

model = joblib.load(MODEL_PATH)

THRESHOLD_LULUS = 19.0

class DataSiswa(BaseModel):
    C1: float
    C2: float
    C3: float
    C4: float
    C5: float
    SAW: float | None = None

@app.get("/")
def home():
    return {
        "message": "API Decision Tree Regressor berjalan",
        "model": "Prediksi nilai Vi tanpa Label",
        "threshold_lulus": THRESHOLD_LULUS
    }

@app.post("/predict")
def predict(data: DataSiswa):
    fitur = np.array([[
        data.C1,
        data.C2,
        data.C3,
        data.C4,
        data.C5
    ]])

    prediksi_vi = model.predict(fitur)[0]

    if prediksi_vi >= THRESHOLD_LULUS:
        status = "LULUS"
    else:
        status = "REMEDIAL"

    return {
        "ml_score": round(float(prediksi_vi), 3),
        "status": status,
        "threshold": THRESHOLD_LULUS
    }