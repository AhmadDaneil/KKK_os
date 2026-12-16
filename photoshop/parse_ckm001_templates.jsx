#target photoshop

app.displayDialogs = DialogModes.NO;

var SOURCE_ROOT = new Folder("C:/Users/USER/Desktop/Pembetulan psd/MINIMALIST/CKM-001");
var SCRIPT_ROOT = new File($.fileName).parent;
var TEMP_OUTPUT = new Folder(SCRIPT_ROOT.fsName + "/.tmp-ckm001");
var RAW_OUTPUT = new File(TEMP_OUTPUT.fsName + "/ckm001-photoshop-raw.json");
var MAX_PREVIEW_WIDTH = 1800;
var JPEG_QUALITY = 10;
var DYNAMIC_FIELDS = {
    namaayah: "father_name",
    namaibu: "mother_name",
    namapengantinlelaki: "groom_name",
    groomname: "groom_name",
    namapengantinperempuan: "bride_name",
    bridename: "bride_name",
    singkatanlelaki: "groom_display",
    groomdisplay: "groom_display",
    singkatanperempuan: "bride_display",
    bridedisplay: "bride_display",
    nama1: "contact_1_name",
    notel1: "contact_1_phone",
    nama2: "contact_2_name",
    notel2: "contact_2_phone",
    nama3: "contact_3_name",
    notel3: "contact_3_phone",
    hari: "day_name",
    tarikh: "event_date",
    tarikhcopy: "event_date",
    tarikhhari: "event_day",
    bulan: "month_year",
    bulanislam: "hijri_date",
    alamat: "full_address",
    fulladdress: "full_address",
    masabersanding: "bersanding_time",
    masajamuanmakan: "meal_time",
    namavenue: "venue_name",
    venuename: "venue_name",
    walimatulurus: "card_title_malay",
    tajukmajlis: "card_title",
    cardtitle: "card_title",
    tajuk: "card_title"
};

function safeValue(callback, fallback) {
    try {
        var value = callback();
        return value === undefined || value === null ? fallback : value;
    } catch (error) {
        return fallback;
    }
}

function jsonString(value) {
    return '"' + String(value)
        .replace(/\\/g, "\\\\")
        .replace(/"/g, '\\"')
        .replace(/\r/g, "\\r")
        .replace(/\n/g, "\\n")
        .replace(/\t/g, "\\t") + '"';
}

function jsonValue(value) {
    if (value === null || value === undefined) {
        return "null";
    }
    if (typeof value === "number") {
        return isFinite(value) ? String(value) : "null";
    }
    if (typeof value === "boolean") {
        return value ? "true" : "false";
    }
    if (value instanceof Array) {
        var arrayItems = [];
        for (var arrayIndex = 0; arrayIndex < value.length; arrayIndex++) {
            arrayItems.push(jsonValue(value[arrayIndex]));
        }
        return "[" + arrayItems.join(",") + "]";
    }
    if (typeof value === "object") {
        var objectItems = [];
        for (var key in value) {
            if (value.hasOwnProperty(key)) {
                objectItems.push(jsonString(key) + ":" + jsonValue(value[key]));
            }
        }
        return "{" + objectItems.join(",") + "}";
    }
    return jsonString(value);
}

function normalizedName(name) {
    return decodeURI(String(name)).toLowerCase().replace(/[^a-z0-9]/g, "");
}

function layerBounds(layer) {
    var bounds = safeValue(function () { return layer.bounds; }, null);
    if (!bounds) {
        return null;
    }
    return {
        left: safeValue(function () { return bounds[0].as("px"); }, null),
        top: safeValue(function () { return bounds[1].as("px"); }, null),
        right: safeValue(function () { return bounds[2].as("px"); }, null),
        bottom: safeValue(function () { return bounds[3].as("px"); }, null)
    };
}

function textColor(textItem) {
    var rgb = safeValue(function () { return textItem.color.rgb; }, null);
    if (!rgb) {
        return null;
    }
    return {
        red: safeValue(function () { return Number(rgb.red); }, null),
        green: safeValue(function () { return Number(rgb.green); }, null),
        blue: safeValue(function () { return Number(rgb.blue); }, null)
    };
}

function textMetadata(layer, layerPath) {
    var textItem = layer.textItem;
    var bounds = layerBounds(layer);
    var position = safeValue(function () {
        return [textItem.position[0].as("px"), textItem.position[1].as("px")];
    }, null);
    var leading = safeValue(function () {
        return textItem.useAutoLeading ? null : textItem.leading.as("pt");
    }, null);
    var layerKey = normalizedName(layer.name);

    return {
        layer: layer.name,
        path: layerPath,
        field: DYNAMIC_FIELDS.hasOwnProperty(layerKey) ? DYNAMIC_FIELDS[layerKey] : null,
        bounds: bounds,
        x: position ? position[0] : (bounds ? (bounds.left + bounds.right) / 2 : null),
        y: position ? position[1] : (bounds ? bounds.bottom : null),
        boxWidth: safeValue(function () { return textItem.width.as("px"); }, null),
        boxHeight: safeValue(function () { return textItem.height.as("px"); }, null),
        postScriptFontName: safeValue(function () { return textItem.font; }, null),
        fontSizePt: safeValue(function () { return textItem.size.as("pt"); }, null),
        tracking: safeValue(function () { return Number(textItem.tracking); }, 0),
        leadingPt: leading,
        alignment: String(safeValue(function () { return textItem.justification; }, "")),
        textType: String(safeValue(function () { return textItem.kind; }, "")),
        color: textColor(textItem)
    };
}

function layerKind(layer) {
    if (layer.typename === "LayerSet") {
        return "group";
    }
    if (safeValue(function () { return layer.kind === LayerKind.TEXT; }, false)) {
        return "text";
    }
    if (safeValue(function () { return layer.kind === LayerKind.SMARTOBJECT; }, false)) {
        return "smart_object";
    }
    return String(safeValue(function () { return layer.kind; }, "art_layer"));
}

function isPhotoPlaceholder(layerName) {
    return /(photo|foto|gambar|imej|image|portrait|placeholder)/i.test(String(layerName));
}

function collectLayers(container, parentPath, metadata) {
    for (var index = 0; index < container.layers.length; index++) {
        var layer = container.layers[index];
        var path = parentPath ? parentPath + "/" + layer.name : layer.name;
        var kind = layerKind(layer);
        var bounds = layerBounds(layer);
        var isText = kind === "text";
        var isPhoto = isPhotoPlaceholder(layer.name);

        metadata.layers.push({
            name: layer.name,
            path: path,
            kind: kind,
            visible: safeValue(function () { return layer.visible; }, null),
            bounds: bounds,
            isPhotoPlaceholder: isPhoto
        });

        if (kind === "group") {
            collectLayers(layer, path, metadata);
            continue;
        }

        if (isText) {
            var textLayer = textMetadata(layer, path);
            metadata.textLayers.push(textLayer);
            if (textLayer.field) {
                metadata.fields.push(textLayer);
            }
        }

        if (isPhoto) {
            metadata.photoPlaceholders.push({
                name: layer.name,
                path: path,
                kind: kind,
                bounds: bounds,
                visible: safeValue(function () { return layer.visible; }, null)
            });
        }
    }
}

function assetKind(fileName) {
    var normalized = normalizedName(fileName.replace(/\.psd$/i, ""));
    if (normalized === "kaddepan") return "front";
    if (normalized === "kadbelakang") return "back";
    if (normalized === "banner") return "banner";
    if (normalized === "banting") return "banting";
    if (normalized === "stickER".toLowerCase()) return "sticker";
    if (normalized.indexOf("kiri") >= 0) return "arrow-left";
    if (normalized.indexOf("kanan") >= 0) return "arrow-right";
    if (normalized === "woodenhanger") return "wooden-hanger";
    return normalized;
}

function hideDynamicText(container) {
    for (var index = 0; index < container.layers.length; index++) {
        var layer = container.layers[index];
        if (layer.typename === "LayerSet") {
            hideDynamicText(layer);
            continue;
        }
        if (layer.kind !== LayerKind.TEXT) {
            continue;
        }
        if (DYNAMIC_FIELDS.hasOwnProperty(normalizedName(layer.name))) {
            layer.visible = false;
        }
    }
}

function writeText(file, content) {
    file.encoding = "UTF8";
    if (!file.open("w")) {
        throw new Error("Could not write " + file.fsName);
    }
    file.write(content);
    file.close();
}

if (!SOURCE_ROOT.exists) {
    throw new Error("Source folder was not found: " + SOURCE_ROOT.fsName);
}
if (!TEMP_OUTPUT.exists && !TEMP_OUTPUT.create()) {
    throw new Error("Could not create parser output folder: " + TEMP_OUTPUT.fsName);
}

var sourceFiles = SOURCE_ROOT.getFiles(function (file) {
    return file instanceof File && /\.psd$/i.test(file.name);
});
sourceFiles.sort(function (left, right) {
    return left.name.toLowerCase() < right.name.toLowerCase() ? -1 : 1;
});

var exportRows = [];
for (var sourceIndex = 0; sourceIndex < sourceFiles.length; sourceIndex++) {
    var sourceFile = sourceFiles[sourceIndex];
    var document = null;
    var kind = assetKind(sourceFile.name);
    try {
        document = app.open(sourceFile);
        var metadata = {
            designCode: "CKM-001",
            theme: "MINIMALIST",
            assetKind: kind,
        sourceName: decodeURI(sourceFile.name),
            width: document.width.as("px"),
            height: document.height.as("px"),
            resolution: document.resolution,
            layers: [],
            textLayers: [],
            fields: [],
            photoPlaceholders: []
        };

        collectLayers(document, "", metadata);
        hideDynamicText(document);
        if (document.mode !== DocumentMode.RGB) {
            document.changeMode(ChangeMode.RGB);
        }
        if (document.width.as("px") > MAX_PREVIEW_WIDTH) {
            document.resizeImage(UnitValue(MAX_PREVIEW_WIDTH, "px"), undefined, undefined, ResampleMethod.BICUBICSHARPER);
        }

        var jpegPath = TEMP_OUTPUT.fsName + "/CKM-001-" + kind + ".jpg";
        var jpegOptions = new JPEGSaveOptions();
        jpegOptions.quality = JPEG_QUALITY;
        jpegOptions.embedColorProfile = true;
        jpegOptions.formatOptions = FormatOptions.STANDARDBASELINE;
        document.saveAs(new File(jpegPath), jpegOptions, true, Extension.LOWERCASE);
        metadata.previewJpeg = jpegPath;
        exportRows.push(metadata);
    } finally {
        if (document) {
            document.close(SaveOptions.DONOTSAVECHANGES);
        }
    }
}

writeText(RAW_OUTPUT, jsonValue(exportRows));
