"""Extract CKM-001 Photoshop layer metadata and prepare live preview assets."""

from __future__ import annotations

import argparse
import json
import shutil
import struct
import subprocess
import tempfile
from pathlib import Path
from typing import Any


PROJECT_ROOT = Path(__file__).resolve().parents[1]
DEFAULT_SOURCE = Path(r"C:\Users\USER\Desktop\Pembetulan psd\MINIMALIST\CKM-001")
DEFAULT_OUTPUT = PROJECT_ROOT / "public" / "images" / "card-previews"
PHOTOSHOP_SCRIPT = PROJECT_ROOT / "photoshop" / "parse_ckm001_templates.jsx"
TEMP_OUTPUT = PROJECT_ROOT / "photoshop" / ".tmp-ckm001"
RAW_METADATA = TEMP_OUTPUT / "ckm001-photoshop-raw.json"
EXPECTED_ASSETS = {
    "ARROW KANAN.psd": "arrow-right",
    "ARROW KIRI.psd": "arrow-left",
    "BANNER.psd": "banner",
    "BANTING.psd": "banting",
    "KAD BELAKANG.psd": "back",
    "KAD DEPAN.psd": "front",
    "STICKER.psd": "sticker",
    "WOODEN HANGER.psd": "wooden-hanger",
}


def read_psd_header(path: Path) -> tuple[int, int, int]:
    """Read PSD signature, version, and canvas dimensions from the file header."""
    with path.open("rb") as psd_file:
        header = psd_file.read(26)

    if len(header) != 26 or header[:4] != b"8BPS":
        raise ValueError(f"Not a valid PSD file: {path}")

    version = struct.unpack(">H", header[4:6])[0]
    height = struct.unpack(">I", header[14:18])[0]
    width = struct.unpack(">I", header[18:22])[0]
    return width, height, version


def percent(value: float | None, extent: float) -> float | None:
    if value is None or not extent:
        return None
    return round(value / extent * 100, 8)


def rgb_hex(color: dict[str, Any] | None) -> str | None:
    if not color:
        return None
    channels = [max(0, min(255, round(float(color[name])))) for name in ("red", "green", "blue")]
    return "#" + "".join(f"{channel:02x}" for channel in channels)


def normalize_alignment(value: str | None) -> str:
    alignment = (value or "").lower()
    if "left" in alignment:
        return "left"
    if "right" in alignment:
        return "right"
    if "justify" in alignment:
        return "justify"
    if "center" in alignment:
        return "center"
    return "unknown"


def normalize_box(bounds: dict[str, Any] | None, width: int, height: int) -> dict[str, Any] | None:
    if not bounds or any(bounds.get(name) is None for name in ("left", "top", "right", "bottom")):
        return None

    left = float(bounds["left"])
    top = float(bounds["top"])
    right = float(bounds["right"])
    bottom = float(bounds["bottom"])
    box_width = right - left
    box_height = bottom - top
    return {
        "left": left,
        "top": top,
        "right": right,
        "bottom": bottom,
        "width": box_width,
        "height": box_height,
        "leftPct": percent(left, width),
        "topPct": percent(top, height),
        "rightPct": percent(right, width),
        "bottomPct": percent(bottom, height),
        "widthPct": percent(box_width, width),
        "heightPct": percent(box_height, height),
    }


def normalize_text_layer(layer: dict[str, Any], width: int, height: int, resolution: float) -> dict[str, Any]:
    bounds = normalize_box(layer.get("bounds"), width, height)
    font_size_pt = layer.get("fontSizePt")
    font_size_px = float(font_size_pt) * resolution / 72 if font_size_pt is not None else None
    text_box_width_px = float(layer["boxWidth"]) * resolution / 72 if layer.get("boxWidth") is not None else None
    text_box_height_px = float(layer["boxHeight"]) * resolution / 72 if layer.get("boxHeight") is not None else None
    tracking = float(layer.get("tracking") or 0)
    leading_pt = layer.get("leadingPt")
    color = layer.get("color")
    x = layer.get("x")
    y = layer.get("y")

    return {
        "field": layer.get("field"),
        "layer": layer.get("layer"),
        "path": layer.get("path"),
        "bounds": bounds,
        "left": bounds["left"] if bounds else None,
        "top": bounds["top"] if bounds else None,
        "right": bounds["right"] if bounds else None,
        "bottom": bounds["bottom"] if bounds else None,
        "width": bounds["width"] if bounds else None,
        "height": bounds["height"] if bounds else None,
        "leftPct": bounds["leftPct"] if bounds else None,
        "topPct": bounds["topPct"] if bounds else None,
        "rightPct": bounds["rightPct"] if bounds else None,
        "bottomPct": bounds["bottomPct"] if bounds else None,
        "widthPct": bounds["widthPct"] if bounds else None,
        "heightPct": bounds["heightPct"] if bounds else None,
        "x": x,
        "y": y,
        "xPct": percent(float(x), width) if x is not None else None,
        "yPct": percent(float(y), height) if y is not None else None,
        "boxWidth": layer.get("boxWidth"),
        "boxHeight": layer.get("boxHeight"),
        "textBoxWidthPx": round(text_box_width_px, 8) if text_box_width_px is not None else None,
        "textBoxHeightPx": round(text_box_height_px, 8) if text_box_height_px is not None else None,
        "textBoxWidthPct": percent(text_box_width_px, width) if text_box_width_px is not None else None,
        "textBoxHeightPct": percent(text_box_height_px, height) if text_box_height_px is not None else None,
        "postScriptFontName": layer.get("postScriptFontName"),
        "font": layer.get("postScriptFontName"),
        "fontSizePt": font_size_pt,
        "fontSizePx": round(font_size_px, 8) if font_size_px is not None else None,
        "tracking": tracking,
        "letterSpacingEm": tracking / 1000,
        "letterSpacingPx": round(font_size_px * tracking / 1000, 8) if font_size_px is not None else None,
        "leadingPt": leading_pt,
        "leadingPx": round(float(leading_pt) * resolution / 72, 8) if leading_pt is not None else None,
        "alignment": normalize_alignment(layer.get("alignment")),
        "alignmentRaw": layer.get("alignment"),
        "textType": layer.get("textType"),
        "color": color,
        "colorHex": rgb_hex(color),
    }


def normalize_layer(layer: dict[str, Any], width: int, height: int) -> dict[str, Any]:
    return {
        "name": layer.get("name"),
        "path": layer.get("path"),
        "kind": layer.get("kind"),
        "visible": layer.get("visible"),
        "bounds": normalize_box(layer.get("bounds"), width, height),
        "isPhotoPlaceholder": bool(layer.get("isPhotoPlaceholder")),
    }


def normalize_asset(raw: dict[str, Any], source_dimensions: dict[str, tuple[int, int]]) -> dict[str, Any]:
    asset_kind = raw["assetKind"]
    width = int(raw["width"])
    height = int(raw["height"])
    resolution = float(raw["resolution"])
    expected_width, expected_height = source_dimensions[asset_kind]
    if (width, height) != (expected_width, expected_height):
        raise ValueError(
            f"Photoshop canvas mismatch for {asset_kind}: "
            f"PSD header={expected_width}x{expected_height}, Photoshop={width}x{height}"
        )

    text_layers = [normalize_text_layer(layer, width, height, resolution) for layer in raw["textLayers"]]
    fields = [field for field in text_layers if field["field"]]
    placeholders = [layer for layer in raw["photoPlaceholders"]]
    return {
        "schemaVersion": 2,
        "designCode": raw["designCode"],
        "theme": raw["theme"],
        "assetKind": asset_kind,
        "assetName": raw["sourceName"],
        "width": width,
        "height": height,
        "resolution": resolution,
        "groups": [
            normalize_layer(layer, width, height)
            for layer in raw["layers"]
            if layer.get("kind") == "group"
        ],
        "layers": [normalize_layer(layer, width, height) for layer in raw["layers"]],
        "textLayers": text_layers,
        "fields": fields,
        "photoPlaceholders": [normalize_layer(layer, width, height) for layer in placeholders],
    }


def run_photoshop(jsx_path: Path) -> None:
    powershell = shutil.which("powershell.exe") or shutil.which("powershell")
    if not powershell:
        raise RuntimeError("Windows PowerShell was not found.")

    with tempfile.TemporaryDirectory(prefix="ckm001-photoshop-") as temporary_directory:
        runner_path = Path(temporary_directory) / "run-photoshop-parser.ps1"
        runner_path.write_text(
            "param([Parameter(Mandatory=$true)][string]$ScriptPath)\n"
            "$ErrorActionPreference = 'Stop'\n"
            "$photoshop = New-Object -ComObject Photoshop.Application\n"
            "$null = $photoshop.DoJavaScriptFile($ScriptPath)\n",
            encoding="utf-8",
        )
        result = subprocess.run(
            [powershell, "-NoProfile", "-ExecutionPolicy", "Bypass", "-File", str(runner_path), str(jsx_path)],
            check=False,
            capture_output=True,
            text=True,
            timeout=900,
        )
        if result.returncode != 0:
            raise RuntimeError(result.stderr.strip() or result.stdout.strip() or "Photoshop metadata extraction failed.")


def convert_to_webp(jpeg_path: Path, webp_path: Path, quality: int) -> None:
    php = shutil.which("php")
    if not php:
        raise RuntimeError("PHP CLI was not found; cannot convert Photoshop preview exports to WebP.")

    php_code = (
        "$source = $argv[1]; $destination = $argv[2]; $quality = (int) $argv[3]; "
        "$image = imagecreatefromjpeg($source); "
        "if ($image === false) { fwrite(STDERR, 'Could not read preview JPEG.'); exit(1); } "
        "if (!imagewebp($image, $destination, $quality)) { imagedestroy($image); "
        "fwrite(STDERR, 'Could not write preview WebP.'); exit(1); } "
        "imagedestroy($image);"
    )
    result = subprocess.run(
        [php, "-r", php_code, str(jpeg_path), str(webp_path), str(quality)],
        check=False,
        capture_output=True,
        text=True,
        timeout=180,
    )
    if result.returncode != 0 or not webp_path.exists() or webp_path.stat().st_size == 0:
        raise RuntimeError(result.stderr.strip() or result.stdout.strip() or f"WebP conversion failed for {jpeg_path.name}.")


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", type=Path, default=DEFAULT_SOURCE)
    parser.add_argument("--output", type=Path, default=DEFAULT_OUTPUT)
    parser.add_argument("--quality", type=int, default=94)
    args = parser.parse_args()

    source_directory = args.source.resolve()
    output_directory = args.output.resolve()
    if not source_directory.is_dir():
        raise SystemExit(f"PSD source directory was not found: {source_directory}")
    if not PHOTOSHOP_SCRIPT.is_file():
        raise SystemExit(f"Photoshop extraction script was not found: {PHOTOSHOP_SCRIPT}")

    files = {path.name.upper(): path for path in source_directory.glob("*.psd")}
    missing = [name for name in EXPECTED_ASSETS if name.upper() not in files]
    if missing:
        raise SystemExit("Missing CKM-001 PSD files: " + ", ".join(missing))

    output_directory.mkdir(parents=True, exist_ok=True)
    source_dimensions: dict[str, tuple[int, int]] = {}
    for file_name, asset_kind in EXPECTED_ASSETS.items():
        width, height, version = read_psd_header(files[file_name.upper()])
        if version not in (1, 2):
            raise SystemExit(f"Unsupported PSD version {version}: {file_name}")
        source_dimensions[asset_kind] = (width, height)

    if TEMP_OUTPUT.exists() and any(TEMP_OUTPUT.iterdir()):
        raise SystemExit(f"Parser output folder contains files from another run: {TEMP_OUTPUT}")
    run_photoshop(PHOTOSHOP_SCRIPT)
    if not RAW_METADATA.is_file():
        raise SystemExit("Photoshop did not create its metadata output.")

    raw_assets = json.loads(RAW_METADATA.read_text(encoding="utf-8"))
    if len(raw_assets) != len(EXPECTED_ASSETS):
        raise SystemExit(f"Expected {len(EXPECTED_ASSETS)} PSDs, Photoshop parsed {len(raw_assets)}.")

    for raw in raw_assets:
        asset = normalize_asset(raw, source_dimensions)
        output_stem = f"{asset['designCode']}-{asset['assetKind']}"
        json_path = output_directory / f"{output_stem}.json"
        json_path.write_text(json.dumps(asset, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")

        jpeg_path = Path(raw["previewJpeg"])
        webp_path = output_directory / f"{output_stem}.webp"
        convert_to_webp(jpeg_path, webp_path, args.quality)
        jpeg_path.unlink(missing_ok=True)

        print(
            f"{asset['assetKind']:14} {asset['width']}x{asset['height']} px | "
            f"{len(asset['layers'])} layers, {len(asset['textLayers'])} text layers, "
            f"{len(asset['photoPlaceholders'])} photo placeholders, {len(asset['fields'])} mapped fields"
        )

    RAW_METADATA.unlink(missing_ok=True)
    TEMP_OUTPUT.rmdir()
    print(f"Wrote CKM-001 live preview metadata and backgrounds to {output_directory}")


if __name__ == "__main__":
    main()
