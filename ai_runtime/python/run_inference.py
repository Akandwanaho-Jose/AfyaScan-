"""
run_inference.py

AI-assisted TB bacilli screening script aligned to the PHP web application.

Accepted arguments:
    --image
    --model
    --output_dir
    --report_dir
    --conf

JSON fields produced for PHP:
    annotated_image
    non_overlap_count
    overlap_count
    total_bacilli
    smear_grade
    interpretation
    review_note
    images_analyzed
"""

from __future__ import annotations

import argparse
import json
import sys
from datetime import datetime
from pathlib import Path
from typing import Any

from ultralytics import YOLO


SUPPORTED_EXTENSIONS = {".jpg", ".jpeg", ".png", ".bmp", ".tif", ".tiff", ".webp"}
DEMO_NON_TB_MESSAGE = "This is not a TB image. Please upload a TB image."
DEFAULT_DOMAIN_MODEL_PATH = Path(__file__).resolve().parents[1] / "models" / "domain_gate.pt"
ACCEPTED_DOMAIN_LABELS = {
    "microscopy",
    "tb_microscopy",
    "tb_smear",
    "sputum_smear",
    "zn_smear",
    "ziehl_neelsen",
    "afb_smear",
}
REJECTED_DOMAIN_LABELS = {
    "non_microscopy",
    "document",
    "paper",
    "signature",
    "general_photo",
    "phone_photo",
    "non_tb",
}


class DomainGateRejectedError(RuntimeError):
    """Raised when the domain gate classifier rejects the input image."""


def parse_arguments() -> argparse.Namespace:
    parser = argparse.ArgumentParser(
        description="Run AI-assisted TB bacilli screening using a trained YOLO model."
    )
    parser.add_argument("--image", required=True, help="Path to one microscopy image.")
    parser.add_argument("--model", required=True, help="Path to the trained YOLO model file.")
    parser.add_argument(
        "--output_dir",
        required=True,
        help="Directory where the annotated image will be saved.",
    )
    parser.add_argument(
        "--report_dir",
        required=True,
        help="Directory where the JSON report will be saved.",
    )
    parser.add_argument(
        "--conf",
        type=float,
        default=0.25,
        help="Confidence threshold for detection. Default: 0.25",
    )
    return parser.parse_args()


def validate_paths(model_path: Path, image_path: Path) -> None:
    if not model_path.exists():
        raise FileNotFoundError(f"Model file not found: {model_path}")
    if not image_path.exists():
        raise FileNotFoundError(f"Image file not found: {image_path}")
    if not image_path.is_file():
        raise ValueError(f"Input path must be a file: {image_path}")
    if image_path.suffix.lower() not in SUPPORTED_EXTENSIONS:
        raise ValueError(DEMO_NON_TB_MESSAGE)


def normalize_label(label: str) -> str:
    return label.strip().lower().replace("-", "_").replace(" ", "_")


def run_domain_gate(image_path: Path) -> dict[str, Any]:
    if not DEFAULT_DOMAIN_MODEL_PATH.exists():
        return {
            "label": "unavailable",
            "normalized_label": "unavailable",
            "confidence": 0.0,
            "decision": "warning",
            "review_note": DEMO_NON_TB_MESSAGE,
            "model_path": str(DEFAULT_DOMAIN_MODEL_PATH),
        }

    classifier = YOLO(str(DEFAULT_DOMAIN_MODEL_PATH))
    results = classifier.predict(source=str(image_path), verbose=False)
    result = results[0]

    if not hasattr(result, "probs") or result.probs is None:
        raise RuntimeError("Domain gate model did not return classification probabilities.")

    top1_index = int(result.probs.top1)
    top1_confidence = float(result.probs.top1conf.item())
    raw_label = str(result.names[top1_index])
    label = normalize_label(raw_label)

    decision = "reject"
    review_note = DEMO_NON_TB_MESSAGE

    if label in ACCEPTED_DOMAIN_LABELS and top1_confidence >= 0.55:
        decision = "accept"
        review_note = (
            "TB sputum smear image verified for screening."
        )

    return {
        "label": raw_label,
        "normalized_label": label,
        "confidence": round(top1_confidence, 4),
        "decision": decision,
        "review_note": review_note,
        "model_path": str(DEFAULT_DOMAIN_MODEL_PATH),
    }


def suggest_smear_grade(total_bacilli: int, fields_examined: int = 1) -> dict[str, str]:
    if fields_examined <= 0:
        return {
            "grade": "Unknown",
            "interpretation": "No valid image fields were analyzed.",
            "note": "Please provide at least one image.",
        }

    bacilli_per_field = total_bacilli / fields_examined

    if total_bacilli == 0:
        grade = "Negative"
        interpretation = "No acid-fast bacilli were detected in the analyzed images."
    elif fields_examined >= 100 and 1 <= total_bacilli <= 9:
        grade = "Scanty"
        interpretation = "A low bacillary load was detected across 100 examined fields."
    elif fields_examined >= 100 and 10 <= total_bacilli <= 99:
        grade = "1+"
        interpretation = "A moderate bacillary load was detected across 100 examined fields."
    elif fields_examined >= 50 and 1 <= bacilli_per_field <= 10:
        grade = "2+"
        interpretation = "A high bacillary load is suggested based on average detections per field."
    elif fields_examined >= 20 and bacilli_per_field > 10:
        grade = "3+"
        interpretation = "A very high bacillary load is suggested based on average detections per field."
    else:
        grade = "AFB detected"
        interpretation = (
            "Acid-fast bacilli were detected, but the number of analyzed images "
            "is not enough for standard smear grading."
        )

    return {
        "grade": grade,
        "interpretation": interpretation,
        "note": (
            "AI-assisted screening output only. Final reporting should be confirmed "
            "by a trained laboratory professional."
        ),
    }


def summarize_result(result: Any, class_names: dict[int, str]) -> dict[str, Any]:
    summary: dict[str, Any] = {
        "total_detections": 0,
        "class_counts": {class_name: 0 for class_name in class_names.values()},
        "detections": [],
    }

    for box in result.boxes:
        class_id = int(box.cls.item())
        confidence = float(box.conf.item())
        class_name = class_names[class_id]

        summary["total_detections"] += 1
        summary["class_counts"][class_name] += 1
        summary["detections"].append(
            {
                "class_id": class_id,
                "class_name": class_name,
                "confidence": round(confidence, 4),
            }
        )

    return summary


def get_class_count(summary: dict[str, Any], target_name: str) -> int:
    counts = summary.get("class_counts", {})
    for class_name, count in counts.items():
        if class_name.strip().lower() == target_name.strip().lower():
            return int(count)
    return 0


def save_report(report: dict[str, Any], report_dir: Path, image_path: Path) -> Path:
    report_dir.mkdir(parents=True, exist_ok=True)
    report_name = f"{image_path.stem}_report.json"
    report_path = report_dir / report_name

    with report_path.open("w", encoding="utf-8") as json_file:
        json.dump(report, json_file, indent=4)

    return report_path


def find_annotated_image(output_dir: Path, image_path: Path) -> Path | None:
    exact_match = output_dir / image_path.name
    if exact_match.exists():
        return exact_match

    candidates = sorted(
        (
            path
            for path in output_dir.glob(f"{image_path.stem}.*")
            if path.is_file() and path.suffix.lower() in SUPPORTED_EXTENSIONS
        ),
        key=lambda path: path.stat().st_mtime,
        reverse=True,
    )

    return candidates[0] if candidates else None


def run_inference(
    model_path: Path,
    image_path: Path,
    output_dir: Path,
    report_dir: Path,
    conf_threshold: float,
) -> dict[str, Any]:
    domain_gate = run_domain_gate(image_path)

    if domain_gate["decision"] == "reject":
        raise DomainGateRejectedError(
            "DOMAIN_REJECTED: "
            f"{domain_gate['review_note']} "
            f"(Predicted label: {domain_gate['label']}, confidence: {domain_gate['confidence']:.2f})"
        )

    model = YOLO(str(model_path))

    output_dir.mkdir(parents=True, exist_ok=True)
    report_dir.mkdir(parents=True, exist_ok=True)

    results = model.predict(
        source=str(image_path),
        conf=conf_threshold,
        save=True,
        project=str(output_dir),
        name=".",
        exist_ok=True,
        verbose=False,
    )

    result = results[0]
    summary = summarize_result(result, model.names)

    non_overlap_count = get_class_count(summary, "Non-overlap")
    overlap_count = get_class_count(summary, "overlap")
    total_bacilli = int(summary["total_detections"])
    grade_info = suggest_smear_grade(total_bacilli=total_bacilli, fields_examined=1)

    annotated_path = find_annotated_image(output_dir, image_path)

    if annotated_path is None:
        raise FileNotFoundError(
            "Inference completed, but no annotated image was found for "
            f"{image_path.name} in {output_dir}"
        )

    speed_info = None
    if hasattr(result, "speed") and isinstance(result.speed, dict):
        speed_info = {
            key: round(float(value), 3)
            for key, value in result.speed.items()
        }

    report: dict[str, Any] = {
        "timestamp": datetime.now().isoformat(),
        "source_image": str(image_path),
        "model_path": str(model_path),
        "domain_gate": domain_gate,
        "annotated_image": str(annotated_path),
        "non_overlap_count": non_overlap_count,
        "overlap_count": overlap_count,
        "total_bacilli": total_bacilli,
        "smear_grade": grade_info["grade"],
        "interpretation": grade_info["interpretation"],
        "review_note": (
            grade_info["note"] + " " + domain_gate["review_note"]
            if domain_gate["decision"] != "accept"
            else grade_info["note"]
        ),
        "images_analyzed": 1,
        "detections": summary["detections"],
        "class_counts": summary["class_counts"],
        "timing_ms": speed_info,
    }

    report_path = save_report(report, report_dir, image_path)
    report["report_path"] = str(report_path)
    return report


def print_summary(report: dict[str, Any]) -> None:
    print("AI-assisted screening result")
    print(
        "Domain gate: "
        f"{report['domain_gate']['label']} "
        f"({report['domain_gate']['confidence']:.2f}, {report['domain_gate']['decision']})"
    )
    print(f"Annotated image: {report['annotated_image']}")
    print(f"Non-overlap count: {report['non_overlap_count']}")
    print(f"Overlap count: {report['overlap_count']}")
    print(f"Total bacilli: {report['total_bacilli']}")
    print(f"Estimated smear grade: {report['smear_grade']}")
    print("For laboratory review only.")


def main() -> None:
    try:
        args = parse_arguments()

        model_path = Path(args.model)
        image_path = Path(args.image)
        output_dir = Path(args.output_dir)
        report_dir = Path(args.report_dir)

        validate_paths(model_path, image_path)

        report = run_inference(
            model_path=model_path,
            image_path=image_path,
            output_dir=output_dir,
            report_dir=report_dir,
            conf_threshold=args.conf,
        )

        print_summary(report)

    except Exception as error:
        print(f"Error: {error}")
        sys.exit(1)


if __name__ == "__main__":
    main()
