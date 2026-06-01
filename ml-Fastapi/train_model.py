import pandas as pd
import joblib
from pathlib import Path
from sklearn.tree import DecisionTreeRegressor
from sklearn.model_selection import train_test_split
from sklearn.metrics import mean_absolute_error, mean_squared_error, r2_score

BASE_DIR = Path(__file__).resolve().parent
DATASET_PATH = BASE_DIR / "DataTrainingNew.csv"
MODEL_PATH = BASE_DIR / "model_vi.pkl"

print("=" * 60)
print("TRAINING MODEL DECISION TREE REGRESSOR")
print("=" * 60)

# =========================
# BACA DATASET
# =========================
df = pd.read_csv(DATASET_PATH)

print("Dataset berhasil dibaca")
print("Kolom:", list(df.columns))
print(df.head())

# =========================
# PREPROCESSING
# =========================
# Ubah koma desimal menjadi titik
df["C2"] = df["C2"].astype(str).str.replace(",", ".", regex=False).astype(float)
df["Vi"] = df["Vi"].astype(str).str.replace(",", ".", regex=False).astype(float)

df["C1"] = df["C1"].astype(float)
df["C3"] = df["C3"].astype(float)
df["C4"] = df["C4"].astype(float)
df["C5"] = df["C5"].astype(float)

print("\nTipe data setelah preprocessing:")
print(df.dtypes)

# =========================
# FITUR DAN TARGET
# =========================
# Tanpa Label
# Model belajar memprediksi nilai Vi dari C1-C5
X = df[["C1", "C2", "C3", "C4", "C5"]]
y = df["Vi"]

# =========================
# SPLIT DATA
# =========================
X_train, X_test, y_train, y_test = train_test_split(
    X,
    y,
    test_size=0.2,
    random_state=42
)

# =========================
# TRAINING MODEL
# =========================
model = DecisionTreeRegressor(
    max_depth=5,
    random_state=42
)

model.fit(X_train, y_train)

# =========================
# EVALUASI
# =========================
y_pred = model.predict(X_test)

mae = mean_absolute_error(y_test, y_pred)
mse = mean_squared_error(y_test, y_pred)
r2 = r2_score(y_test, y_pred)

print("\nHASIL EVALUASI MODEL")
print("-" * 60)
print(f"MAE : {mae:.4f}")
print(f"MSE : {mse:.4f}")
print(f"R2  : {r2:.4f}")

# =========================
# SIMPAN MODEL
# =========================
joblib.dump(model, MODEL_PATH)

print("\nModel berhasil disimpan sebagai:")
print(MODEL_PATH)
print("=" * 60)