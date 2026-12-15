import os, socket
from flask import Flask, jsonify, request
import store

app = Flask(__name__)

@app.get("/")
def home():
    title = os.getenv("APP_TITLE", "Todo API - Day 2 - With PostgreSQL")
    host = socket.gethostname()
    return jsonify(app=title, served_by=host)

@app.get("/health")
def health():
    return jsonify(status="ok")

@app.get("/todos")
def list_todos():
    return jsonify(store.all_todos())

@app.post("/todos")
def add_todo():
    title = request.form.get("title", "").strip()
    if not title:
        return jsonify(error="no title"), 400
    return jsonify(store.add_todo(title)), 201
