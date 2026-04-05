from fastapi import FastAPI, HTTPException
from pydantic import BaseModel
from pathlib import Path
import yaml
from validator import run_all_validations, load_yaml
from fastapi.middleware.cors import CORSMiddleware

app = FastAPI(title="PreLab Core API")
 
 

origins = [
    "https://tomekst123.synology.me",
    "https://tomekst123.synology.me:444",
     
     
     
     
    "http://localhost:3000",
]

app.add_middleware(
    CORSMiddleware,
    allow_origins=origins,
    allow_credentials=True,
    allow_methods=["*"],  
    allow_headers=["*"],  
)
 

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / "data"

@app.get("/catalog")
def get_catalog():
    return load_yaml(DATA / "components.yaml")

@app.get("/presets")
def get_presets():
    return load_yaml(DATA / "presets.yaml")

class ValidateBody(BaseModel):
     
    mode: str = "local"

@app.post("/validate")
def validate_endpoint(body: ValidateBody):
    try:
        msg = run_all_validations()
        return {"status": "ok", "message": msg}
    except Exception as e:
        raise HTTPException(status_code=400, detail=str(e))

@app.get("/validate")
def validate_get():
    from .validator import run_all_validations
    return {"status": "ok", "message": run_all_validations()}
