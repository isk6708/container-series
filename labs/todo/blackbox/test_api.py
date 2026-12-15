import json, os, time
from urllib.request import urlopen

BASE = os.getenv("BASE_URL", "http://localhost:8126")

def wait_until_ready(seconds=15):
    for _ in range(seconds):
        try:
            return urlopen(f"{BASE}/health")
        except OSError:
            time.sleep(1)
    raise RuntimeError(f"{BASE} never became ready")

def test_create_then_read():
    wait_until_ready()
    made = json.load(urlopen(f"{BASE}/todos", data=b"title=Ship+it"))
    assert made in json.load(urlopen(f"{BASE}/todos"))
