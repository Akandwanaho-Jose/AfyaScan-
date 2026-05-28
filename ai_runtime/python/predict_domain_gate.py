"""
predict_domain_gate.py

Quick utility to test the trained domain gate classifier on one image.
"""

from __future__ import annotations

import argparse
from pathlib import Path

from ultralytics import YOLO


PROJECT_ROOT = Path(__file__).resolve().parents[1]
DEFAULT_MODEL_PATH = PROJECT_ROOT / "models" / "domain_gate.pt"


def parse_arguments() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Predict microscopy vs non-microscopy for one image.")
    parser.add_argument("--image", type=Path, required=True, help="Path to the image to classify.")
    parser.add_argument(
        "--model",
        type=Path,
        default=DEFAULT_MODEL_PATH,
        help="Path to the trained domain gate model.",
    )
    return parser.parse_args()


def main() -> None:
    args = parse_arguments()

    if not args.image.is_file():
        raise FileNotFoundError(f"Image not found: {args.image}")

    if not args.model.is_file():
        raise FileNotFoundError(f"Model not found: {args.model}")

    model = YOLO(str(args.model))
    result = model.predict(source=str(args.image), verbose=False)[0]

    if result.probs is None:
        raise RuntimeError("Classification output is missing probabilities.")

    top1 = int(result.probs.top1)
    confidence = float(result.probs.top1conf.item())
    label = str(result.names[top1])

    print(f"Predicted class: {label}")
    print(f"Confidence: {confidence:.4f}")


if __name__ == "__main__":
    main()
