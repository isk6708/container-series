FROM python:3.13-slim AS base
WORKDIR /app
COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
EXPOSE 5000

FROM base AS dev
COPY requirements-dev.txt .
RUN pip install --no-cache-dir -r requirements-dev.txt
COPY . .
CMD ["flask", "run", "--debug", "--host=0.0.0.0"]

FROM base AS prod
ENV DATA_DIR=/data
RUN useradd -u 10001 app && mkdir /data && chown app /data
COPY app.py store.py ./
USER app
CMD ["gunicorn", "-b", "0.0.0.0:5000", "--threads", "4", "app:app"]
