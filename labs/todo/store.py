"""SQLite by default. PostgreSQL when DATABASE_URL is set."""
import os, sqlite3
from contextlib import closing

def _connect():
    url = os.getenv("DATABASE_URL")
    if url:
        import psycopg
        db = psycopg.connect(url)
        db.execute("CREATE TABLE IF NOT EXISTS todos "
                   "(id SERIAL PRIMARY KEY, title TEXT NOT NULL)")
        db.commit()
        return db, "%s"
        # return psycopg.connect(url), "%s"
    folder = os.getenv("DATA_DIR", ".")
    db = sqlite3.connect(os.path.join(folder, "todo.db"))
    db.execute("CREATE TABLE IF NOT EXISTS todos "
               "(id INTEGER PRIMARY KEY, title TEXT NOT NULL)")
    return db, "?"

def all_todos():
    db, _ = _connect()
    with closing(db):
        rows = db.execute("SELECT id, title FROM todos ORDER BY id").fetchall()
    return [{"id": r[0], "title": r[1]} for r in rows]

def add_todo(title):
    db, mark = _connect()
    with closing(db):
        sql = f"INSERT INTO todos (title) VALUES ({mark}) RETURNING id"
        new_id = db.execute(sql, (title,)).fetchone()[0]
        db.commit()
    return {"id": new_id, "title": title}
