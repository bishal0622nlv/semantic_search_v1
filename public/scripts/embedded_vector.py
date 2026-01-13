import torch
from transformers import AutoTokenizer, AutoModel
from typing import List
import sys
import json

inputVar = sys.argv[1]

MODEL_NAME = "sentence-transformers/all-MiniLM-L6-v2"

# Load tokenizer and model once
tokenizer = AutoTokenizer.from_pretrained(MODEL_NAME)
model = AutoModel.from_pretrained(MODEL_NAME)
model.eval()


def mean_pooling(model_output, attention_mask):
    """
    Mean pooling to get sentence embeddings
    """
    token_embeddings = model_output.last_hidden_state
    input_mask_expanded = attention_mask.unsqueeze(-1).expand(token_embeddings.size()).float()
    return torch.sum(token_embeddings * input_mask_expanded, dim=1) / torch.clamp(
        input_mask_expanded.sum(dim=1), min=1e-9
    )


def text_to_vector(text: str) -> List[float]:
    """
    Convert text into a dense vector embedding.
    """
    encoded = tokenizer(
        text,
        padding=True,
        truncation=True,
        return_tensors="pt"
    )

    with torch.no_grad():
        model_output = model(**encoded)

    sentence_embedding = mean_pooling(model_output, encoded["attention_mask"])
    sentence_embedding = torch.nn.functional.normalize(sentence_embedding, p=2, dim=1)

    return sentence_embedding[0].tolist()


# Example usage
if __name__ == "__main__":
    vector = text_to_vector(inputVar)
    # Output the full vector as JSON for PHP to parse
    print(json.dumps(vector))
    sys.stdout.flush()

