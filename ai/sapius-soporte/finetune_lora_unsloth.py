"""
Fine-Tuning LoRA (QLoRA) de Qwen2.5-1.5B-Instruct para Sapius Soporte.
Ejecutar en Google Colab (GPU T4 gratuita) o GPU local con Unsloth.

1. Exporta el dataset desde Laravel:
   php artisan support-bot:export-dataset
2. Sube `sapius_support_dataset.jsonl` junto a este script.
3. Ejecuta este script para generar el archivo `.gguf` en `./sapius-soporte-gguf/`.
4. Sube el `.gguf` a `/home/ollama/` en sapius-vps y actualiza el Modelfile:
   FROM /root/.ollama/unsloth.Q4_K_M.gguf
"""

from datasets import load_dataset
from trl import SFTTrainer
from transformers import TrainingArguments
from unsloth import FastLanguageModel, is_bfloat16_supported

MODEL_NAME = "Qwen/Qwen2.5-1.5B-Instruct"
DATASET_PATH = "sapius_support_dataset.jsonl"
OUTPUT_DIR = "sapius_lora_outputs"

model, tokenizer = FastLanguageModel.from_pretrained(
    model_name=MODEL_NAME,
    max_seq_length=2048,
    dtype=None,
    load_in_4bit=True,
)

model = FastLanguageModel.get_peft_model(
    model,
    r=16,
    target_modules=["q_proj", "k_proj", "v_proj", "o_proj", "gate_proj", "up_proj", "down_proj"],
    lora_alpha=16,
    lora_dropout=0,
    bias="none",
    use_gradient_checkpointing="unsloth",
    random_state=42,
)

dataset = load_dataset("json", data_files=DATASET_PATH, split="train")


def format_chat(example):
    text = tokenizer.apply_chat_template(
        example["messages"],
        tokenize=False,
        add_generation_prompt=False,
    )
    return {"text": text}


dataset = dataset.map(format_chat, remove_columns=dataset.column_names)

trainer = SFTTrainer(
    model=model,
    tokenizer=tokenizer,
    train_dataset=dataset,
    dataset_text_field="text",
    max_seq_length=2048,
    args=TrainingArguments(
        per_device_train_batch_size=2,
        gradient_accumulation_steps=4,
        warmup_ratio=0.1,
        num_train_epochs=3,
        learning_rate=2e-4,
        fp16=not is_bfloat16_supported(),
        bf16=is_bfloat16_supported(),
        logging_steps=10,
        output_dir=OUTPUT_DIR,
        optim="adamw_8bit",
    ),
)

trainer.train()

# Exportar modelo cuantizado GGUF listo para Ollama en sapius-vps
model.save_pretrained_gguf(
    "sapius-soporte-gguf",
    tokenizer,
    quantization_method="q4_k_m",
)
print("Exportación completada en ./sapius-soporte-gguf/")
