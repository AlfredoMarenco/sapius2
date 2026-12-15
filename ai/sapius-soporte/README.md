# Red Neuronal Moldeable Open-Source: `sapius-soporte:v1`

Este directorio contiene la configuración y herramientas para operar y entrenar la red neuronal abierta de soporte técnico/administrativo de Sapius.

## 1. Arquitectura y Garantía de Rendimiento en `sapius-vps`
El contenedor `sapius-ollama` corre aislado en `127.0.0.1:11434` con 5 candados del Kernel Linux (`cgroups`):
- `--cpus="2.5"` y `--cpu-shares=256` (baja prioridad): 5.5 núcleos quedan intocables para MySQL, PHP-FPM y exámenes.
- `--memory="2.8g" --memory-swap="2.8g"`: techo duro de RAM.
- `OLLAMA_NUM_PARALLEL=1` y `OLLAMA_MAX_QUEUE=4`: atiende de 1 en 1 sin saturar CPU.
- `OLLAMA_KEEP_ALIVE=10m`: libera la RAM automáticamente tras 10 minutos sin uso.
- Guardián en Laravel (`OLLAMA_MAX_SERVER_LOAD=5.0`): si el servidor tiene carga alta, Laravel salta directo a `local_kb` en `<20 ms`.

## 2. Moldear comportamiento rápido (`Modelfile`)
1. Edita `ai/sapius-soporte/Modelfile`.
2. En `sapius-vps`, copia el archivo a `/home/ollama/Modelfile` y ejecuta:
   ```bash
   docker exec sapius-ollama ollama create sapius-soporte:v1 -f /root/.ollama/Modelfile
   ```

## 3. Fine-Tuning real de pesos (LoRA con Unsloth)
1. Exporta el dataset desde Laravel (artículos KB + blindaje académico + tickets resueltos anonimizados):
   ```bash
   php artisan support-bot:export-dataset
   ```
2. Sube `storage/app/support-bot/sapius_support_dataset.jsonl` y `finetune_lora_unsloth.py` a Google Colab (GPU T4).
3. Al finalizar, sube el `.gguf` generado a `/home/ollama/sapius-soporte-lora-q4_k_m.gguf` en `sapius-vps`, cambia la primera línea de `Modelfile` a `FROM /root/.ollama/sapius-soporte-lora-q4_k_m.gguf` y recompila con `ollama create sapius-soporte:v1 -f /root/.ollama/Modelfile`.
