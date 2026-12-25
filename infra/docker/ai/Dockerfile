# Development image for apps/ai (FastAPI). Source is bind-mounted.
FROM python:3.12-slim

COPY --from=ghcr.io/astral-sh/uv:latest /uv /uvx /usr/local/bin/

# Keep the venv outside the bind mount; use the image's Python 3.12
# (overrides python-preference=only-managed used for local Windows dev).
ENV UV_PROJECT_ENVIRONMENT=/opt/venv \
    UV_PYTHON_PREFERENCE=only-system \
    PATH="/opt/venv/bin:$PATH" \
    PYTHONUNBUFFERED=1

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq5 tesseract-ocr \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app
EXPOSE 8000
ENTRYPOINT ["sh", "-c", "uv sync && exec \"$@\"", "--"]
CMD ["uvicorn", "app.main:app", "--host", "0.0.0.0", "--port", "8000"]
