#!/usr/bin/env bash
set -euo pipefail

# Despliegue blindado de Ollama + modelo moldeable sapius-soporte:v1 en sapius-vps
# Garantiza que el kernel de Linux limite CPU y RAM para no afectar exámenes ni MySQL.

OLLAMA_DIR="/home/ollama"
CONTAINER_NAME="sapius-ollama"
BASE_MODEL="qwen2.5:1.5b"
CUSTOM_MODEL="sapius-soporte:v1"

mkdir -p "${OLLAMA_DIR}"

if [ -f "./Modelfile" ] && [ "$(realpath ./Modelfile)" != "$(realpath "${OLLAMA_DIR}/Modelfile" 2>/dev/null || echo "")" ]; then
    cp ./Modelfile "${OLLAMA_DIR}/Modelfile"
fi

if docker ps -a --format '{{.Names}}' | grep -qx "${CONTAINER_NAME}"; then
    docker rm -f "${CONTAINER_NAME}"
fi

docker run -d \
    --name "${CONTAINER_NAME}" \
    --restart unless-stopped \
    -p 127.0.0.1:11434:11434 \
    --cpus="2.5" \
    --cpu-shares=256 \
    --memory="2.8g" \
    --memory-swap="2.8g" \
    -e OLLAMA_NUM_PARALLEL=1 \
    -e OLLAMA_MAX_QUEUE=4 \
    -e OLLAMA_MAX_LOADED_MODELS=1 \
    -e OLLAMA_KEEP_ALIVE=10m \
    -v "${OLLAMA_DIR}:/root/.ollama" \
    ollama/ollama:latest

echo "Esperando a que Ollama responda en 127.0.0.1:11434..."
for i in $(seq 1 30); do
    if curl -fsS http://127.0.0.1:11434/api/tags >/dev/null 2>&1; then
        break
    fi
    sleep 1
done

docker exec "${CONTAINER_NAME}" ollama pull "${BASE_MODEL}"
docker exec "${CONTAINER_NAME}" ollama create "${CUSTOM_MODEL}" -f /root/.ollama/Modelfile

echo "Listo: ${CUSTOM_MODEL} activo en 127.0.0.1:11434 con jaula de 2.5 CPUs y 2.8 GB RAM."
