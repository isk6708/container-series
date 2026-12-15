import pytest
from app import app

@pytest.fixture
def client(tmp_path, monkeypatch):
    monkeypatch.delenv("DATABASE_URL", raising=False)
    monkeypatch.setenv("DATA_DIR", str(tmp_path))
    return app.test_client()

def test_title_is_required(client):
    assert client.post("/todos", data={"title": " "}).status_code == 400

def test_added_todo_is_listed(client):
    client.post("/todos", data={"title": "Buy milk"})
    assert client.get("/todos").json == [{"id": 1, "title": "Buy milk"}]
