"""Extract PSD layer metrics and CKP-002 live-preview layout without modifying the PSDs."""

from __future__ import annotations

import argparse
import copy
import hashlib
import json
import math
import struct
from io import BytesIO
from pathlib import Path
from typing import Any, BinaryIO

from audit_psd_preview_fonts import EngineReader, assign_visibility, read_u32


ITEMS = {
    "KAD DEPAN": "card-front",
    "KAD BELAKANG": "card-back",
    "BANNER": "banner",
    "BANTING": "bunting",
    "ARROW KIRI": "arrow-left",
    "ARROW KANAN": "arrow-right",
    "STICKER": "sticker",
    "WOODEN HANGER": "wooden-hanger",
}

FIELDS = {
    "walimatul urus": "card_title_malay",
    "ke majlis perkahwinan": "banner_title",
    "singkatanlelaki": "groom_display",
    "singkatanperempuan": "bride_display",
    "hari": "day_name_malay",
    "tarikh": "event_date",
    "namaayah": "father_name",
    "namaibu": "mother_name",
    "namapengantinlelaki": "groom_name",
    "namapengantinperempuan": "bride_name",
    "tarikhhari": "event_day",
    "bulan": "month_year",
    "bulanislam": "hijri_date",
    "masajamuanmakan": "meal_time",
    "masabersanding": "bersanding_time",
    "nama1": "contact_1_name",
    "notel1": "contact_1_phone",
    "nama2": "contact_2_name",
    "notel2": "contact_2_phone",
    "nama3": "contact_3_name",
    "notel3": "contact_3_phone",
    "alamat": "full_address",
}

ALIGNMENTS = {0: "left", 1: "right", 2: "center", 3: "justify-left",
              4: "justify-right", 5: "justify-center", 6: "justify-all"}


def bounds(rect: tuple[int, int, int, int], width: int, height: int) -> dict[str, Any]:
    top, left, bottom, right = rect
    pixels = {"left": left, "top": top, "right": right, "bottom": bottom,
              "width": right - left, "height": bottom - top}
    return {"px": pixels, "percent": {key: value * 100 / (width if key in
            ("left", "right", "width") else height) for key, value in pixels.items()}}


def color_details(color: dict[str, Any] | None, cmyk_transform: Any) -> dict[str, Any] | None:
    if not color:
        return None
    values = color.get("Values", [])
    model = color.get("Type")
    if model == 1 and len(values) >= 4:
        rgb = values[1:4]
    elif model == 0 and len(values) >= 2:
        rgb = [values[1]] * 3
    elif model == 2 and len(values) >= 5 and cmyk_transform is not None:
        from PIL import Image, ImageCms

        sample = Image.new("CMYK", (1, 1), tuple(round(max(0, min(1, value)) * 255) for value in values[1:5]))
        rgb = [channel / 255 for channel in ImageCms.applyTransform(sample, cmyk_transform).getpixel((0, 0))]
    else:
        return {"model": model, "values": values, "hex": None}
    channels = [max(0, min(255, round(value * 255))) for value in rgb]
    return {"model": model, "values": values, "hex": "#" + "".join(f"{value:02x}" for value in channels),
            "alpha": values[0]}


def text_details(data: bytes, resolution: float, cmyk_transform: Any) -> dict[str, Any]:
    index = data.find(b"/EngineDict")
    if index < 0:
        raise ValueError("TypeTool layer has no EngineData")
    document = EngineReader(data[data.rfind(b"<<", 0, index):]).value()
    engine = document["EngineDict"]
    resources = document.get("ResourceDict", document.get("DocumentResources", {}))
    fonts = resources["FontSet"]
    transform = struct.unpack_from(">6d", data, 2)
    vertical_scale = math.hypot(transform[2], transform[3])
    horizontal_scale = math.hypot(transform[0], transform[1])
    text = engine.get("Editor", {}).get("Text", "")
    style_runs = engine["StyleRun"]
    default_style = style_runs.get("DefaultRunData", {}).get("StyleSheet", {}).get("StyleSheetData", {})
    paragraph_runs = engine["ParagraphRun"]
    paragraphs = []
    cursor = 0
    for run, length in zip(paragraph_runs["RunArray"], paragraph_runs["RunLengthArray"]):
        properties = run.get("ParagraphSheet", {}).get("Properties", {})
        justification = properties.get("Justification", 0)
        paragraphs.append({"start": cursor, "length": int(length),
                           "alignment": ALIGNMENTS.get(justification, str(justification)),
                           "autoLeading": properties.get("AutoLeading"),
                           "spaceBefore": properties.get("SpaceBefore"),
                           "spaceAfter": properties.get("SpaceAfter")})
        cursor += int(length)
    cursor = 0
    runs = []
    for run, length in zip(style_runs["RunArray"], style_runs["RunLengthArray"]):
        style = default_style | run.get("StyleSheet", {}).get("StyleSheetData", {})
        size = float(style.get("FontSize", 0))
        effective_size = size * vertical_scale * float(style.get("VerticalScale", 1))
        leading = float(style.get("Leading", 0))
        auto_leading = bool(style.get("AutoLeading", True))
        fragment = text[cursor:cursor + int(length)]
        auto_ratio = next((paragraph["autoLeading"] or 1.2 for paragraph in paragraphs
                           if paragraph["start"] <= cursor < paragraph["start"] + paragraph["length"]), 1.2)
        runs.append({
            "start": cursor, "length": int(length), "text": fragment,
            "fontPostScript": fonts[int(style.get("Font", 0))]["Name"],
            "fontSizePxBeforeTransform": size,
            "fontSizePx": effective_size,
            "fontSizePt": effective_size * 72 / resolution,
            "tracking": style.get("Tracking", 0),
            "letterSpacingEm": float(style.get("Tracking", 0)) / 1000,
            "horizontalScale": style.get("HorizontalScale", 1),
            "verticalScale": style.get("VerticalScale", 1),
            "autoLeading": auto_leading,
            "leadingPx": leading * vertical_scale, "autoLeadingRatio": auto_ratio,
            "lineHeightPx": (effective_size * auto_ratio
                             if auto_leading else leading * vertical_scale),
            "baselineShift": style.get("BaselineShift", 0),
            "fauxBold": bool(style.get("FauxBold")),
            "fauxItalic": bool(style.get("FauxItalic")),
            "fill": color_details(style.get("FillColor"), cmyk_transform),
        })
        cursor += int(length)
    shapes = engine.get("Rendered", {}).get("Shapes", {}).get("Children", [])
    shape_type = shapes[0].get("ShapeType") if shapes else None
    return {"text": text, "transform": list(transform), "horizontalScale": horizontal_scale,
            "verticalScale": vertical_scale, "shapeType": shape_type,
            "runs": runs, "paragraphs": paragraphs}


def read_layers(stream: BinaryIO, width: int, height: int, resolution: float, cmyk_transform: Any) -> list[dict[str, Any]]:
    count = abs(struct.unpack(">h", stream.read(2))[0])
    layers = []
    for index in range(count):
        rect = struct.unpack(">iiii", stream.read(16))
        channels = struct.unpack(">H", stream.read(2))[0]
        stream.seek(channels * 6, 1)
        blend = stream.read(12)
        extra = stream.read(read_u32(stream))
        offset = 0
        mask_size = struct.unpack_from(">I", extra, offset)[0]
        mask = bounds(struct.unpack_from(">iiii", extra, offset + 4), width, height) if mask_size >= 16 else None
        offset += 4 + mask_size
        size = struct.unpack_from(">I", extra, offset)[0]
        offset += 4 + size
        size = 1 + extra[offset]
        name = extra[offset + 1:offset + size].decode("mac_roman", errors="replace")
        offset += size + (-size) % 4
        blocks = {}
        while offset + 12 <= len(extra):
            key = extra[offset + 4:offset + 8]
            size = struct.unpack_from(">I", extra, offset + 8)[0]
            blocks[key] = extra[offset + 12:offset + 12 + size]
            offset += 12 + size + (size & 1)
        if b"luni" in blocks:
            raw = blocks[b"luni"]
            name = raw[4:4 + struct.unpack_from(">I", raw)[0] * 2].decode("utf-16-be")
        divider = blocks.get(b"lsdk", blocks.get(b"lsct"))
        layer = {"index": index, "name": name, "rect": rect, "bounds": bounds(rect, width, height),
                 "opacity": blend[8], "clipping": bool(blend[9]), "flags": blend[10],
                 "section": struct.unpack_from(">I", divider)[0] if divider else None,
                 "userMask": mask, "kind": "group" if divider else "pixel"}
        if b"TySh" in blocks:
            layer["kind"] = "text"
            layer["typeTool"] = text_details(blocks[b"TySh"], resolution, cmyk_transform)
        elif b"SoLd" in blocks or b"SoLE" in blocks:
            layer["kind"] = "smart-object"
        elif b"vmsk" in blocks or b"vsms" in blocks:
            layer["kind"] = "shape"
        normalized = name.strip().lower()
        if normalized in ("gambar", "mask"):
            layer["role"] = "photo" if normalized == "gambar" else "photo-mask"
        elif normalized == "qrlocation":
            layer["role"] = "qr"
        layers.append(layer)
    assign_visibility(layers, width, height)
    return layers


def read_resources(resources: bytes) -> tuple[float, Any]:
    offset = 0
    resolution = 72.0
    profile = None
    while offset + 12 <= len(resources) and resources[offset:offset + 4] == b"8BIM":
        resource_id = struct.unpack_from(">H", resources, offset + 4)[0]
        name_size = 1 + resources[offset + 6]
        offset += 6 + name_size + (name_size % 2)
        size = struct.unpack_from(">I", resources, offset)[0]
        offset += 4
        if resource_id == 0x03ED and size >= 16:
            resolution = struct.unpack_from(">I", resources, offset)[0] / 65536
        if resource_id == 0x040F:
            profile = resources[offset:offset + size]
        offset += size + (size % 2)
    transform = None
    if profile:
        from PIL import ImageCms

        source_profile = ImageCms.ImageCmsProfile(BytesIO(profile))
        if source_profile.profile.xcolor_space.strip() == "CMYK":
            transform = ImageCms.buildTransformFromOpenProfiles(
                source_profile, ImageCms.createProfile("sRGB"), "CMYK", "RGB"
            )
    return resolution, transform


def inspect(path: Path) -> dict[str, Any]:
    with path.open("rb") as stream:
        header = stream.read(26)
        if header[:4] != b"8BPS" or struct.unpack_from(">H", header, 4)[0] != 1:
            raise ValueError("Only PSD version 1 is supported")
        height, width = struct.unpack_from(">II", header, 14)
        stream.seek(read_u32(stream), 1)
        resources = stream.read(read_u32(stream))
        resolution, cmyk_transform = read_resources(resources)
        end = stream.tell() + 4 + read_u32(stream)
        size = read_u32(stream)
        if size:
            layers = read_layers(stream, width, height, resolution, cmyk_transform)
        else:
            layers = []
            stream.seek(read_u32(stream), 1)
            while stream.tell() + 12 <= end:
                signature, key = stream.read(4), stream.read(4)
                size = int.from_bytes(stream.read(8 if signature == b"8B64" else 4), "big")
                start = stream.tell()
                if key in (b"Lr16", b"Lr32", b"Layr"):
                    layers = read_layers(stream, width, height, resolution, cmyk_transform)
                    break
                stream.seek(start + size + (-size) % 4)
    return {"width": width, "height": height, "resolution": resolution, "layers": layers}


def redact_audit_text(document: dict[str, Any]) -> dict[str, Any]:
    report = copy.deepcopy(document)
    for layer in report["layers"]:
        tool = layer.get("typeTool")
        if tool:
            tool.pop("text", None)
            for run in tool["runs"]:
                run.pop("text", None)
    return report


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("source", type=Path)
    parser.add_argument("--audit", type=Path, required=True)
    parser.add_argument("--layout", type=Path, required=True)
    parser.add_argument("--include-text", action="store_true", help="Include template text in the audit output")
    arguments = parser.parse_args()
    audit = {}
    layout = {"designCode": "CKP-002", "items": {}}
    for source_name, item in ITEMS.items():
        path = arguments.source / (source_name + ".psd")
        document = inspect(path)
        document["sha256"] = hashlib.sha256(path.read_bytes()).hexdigest()
        audit[item] = document if arguments.include_text else redact_audit_text(document)
        fields = []
        for layer in document["layers"]:
            field = FIELDS.get(layer["name"].strip().lower())
            if not field or not layer.get("effective_visible") or layer["kind"] != "text":
                continue
            tool = layer["typeTool"]
            run = next((run for run in tool["runs"] if run["text"].strip()), None)
            if not run:
                continue
            fields.append({"field": field, "layer": layer["name"], "bounds": layer["bounds"],
                           "transform": tool["transform"], "shapeType": tool["shapeType"], "style": {key: value for key, value in run.items()
                           if key not in ("text", "start", "length")},
                           "alignment": tool["paragraphs"][0]["alignment"] if tool["paragraphs"] else "left"})
        photo_layers = [{"layer": layer["name"], "role": layer["role"], "bounds": layer["bounds"]}
                        for layer in document["layers"] if layer.get("role") in ("photo", "photo-mask")
                        and layer.get("effective_visible")]
        qr = next((layer["bounds"]["px"] for layer in document["layers"]
                   if layer.get("role") == "qr" and layer.get("effective_visible")), None)
        layout["items"][item] = {"width": document["width"], "height": document["height"],
                                 "resolution": document["resolution"], "fields": fields,
                                 "photoLayers": photo_layers, "qr": qr}
    for destination, data in ((arguments.audit, audit), (arguments.layout, layout)):
        destination.write_text(json.dumps(data, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


if __name__ == "__main__":
    main()
