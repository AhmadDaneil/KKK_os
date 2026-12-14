#target photoshop

/* Export artwork from DESIGN ONLY and customer text positions from MASTER PSD files. */
app.displayDialogs = DialogModes.NO;

var MASTER_ROOT = new Folder("\\\\KINGAi\\KAD KAHWIN\\MASTER");
var DESIGN_ONLY_ROOT = new Folder("\\\\KINGAi\\KAD KAHWIN\\CARD DESIGN ONLY (NO DETAILS)");
var SCRIPT_FILE = new File($.fileName);
var PROJECT_ROOT = SCRIPT_FILE.parent.parent;
var OUTPUT_ROOT = new Folder(PROJECT_ROOT.fsName + "/public/images/card-previews");
var ONLY_CODE = "";
var OUTPUT_WIDTH = 780;
var JPEG_QUALITY = 9;
var DYNAMIC_FIELDS = {
    namaayah: "father_name",
    namaibu: "mother_name",
    namapengantinlelaki: "groom_name",
    namapengantinperempuan: "bride_name",
    singkatanlelaki: "groom_display",
    singkatanperempuan: "bride_display",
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
    masabersanding: "bersanding_time",
    masajamuanmakan: "meal_time"
};

if (!OUTPUT_ROOT.exists) {
    OUTPUT_ROOT.create();
}

var logFile = new File(SCRIPT_FILE.parent.fsName + "/export_master_live_preview.log");
logFile.open("a");
logFile.writeln("Start " + new Date().toString());

function safeValue(callback, fallback) {
    try {
        var value = callback();
        return value === undefined || value === null ? fallback : value;
    } catch (error) {
        return fallback;
    }
}

function normalizedName(name) {
    return String(name).toLowerCase().replace(/[^a-z0-9]/g, "");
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

function boundsInPixels(layer) {
    var bounds = layer.bounds;
    return {
        left: bounds[0].as("px"),
        top: bounds[1].as("px"),
        right: bounds[2].as("px"),
        bottom: bounds[3].as("px")
    };
}

function rgbColor(textItem) {
    var color = safeValue(function () {
        return textItem.color.rgb;
    }, null);
    if (!color) {
        return null;
    }
    return {
        red: safeValue(function () { return color.red; }, null),
        green: safeValue(function () { return color.green; }, null),
        blue: safeValue(function () { return color.blue; }, null)
    };
}

function textLayerMetadata(layer, fieldName) {
    var bounds = boundsInPixels(layer);
    var item = layer.textItem;
    var position = safeValue(function () {
        return [item.position[0].as("px"), item.position[1].as("px")];
    }, null);
    var leading = safeValue(function () {
        if (item.useAutoLeading) {
            return null;
        }
        return item.leading.as("pt");
    }, null);

    return {
        field: fieldName,
        layer: layer.name,
        left: bounds.left,
        top: bounds.top,
        right: bounds.right,
        bottom: bounds.bottom,
        x: position ? position[0] : (bounds.left + bounds.right) / 2,
        y: position ? position[1] : bounds.bottom,
        boxWidth: safeValue(function () { return item.width.as("px"); }, null),
        boxHeight: safeValue(function () { return item.height.as("px"); }, null),
        font: safeValue(function () { return item.font; }, "Arial"),
        fontSizePt: safeValue(function () { return item.size.as("pt"); }, null),
        tracking: safeValue(function () { return item.tracking; }, 0),
        leadingPt: leading,
        alignment: String(safeValue(function () { return item.justification; }, "Justification.CENTER")),
        textType: String(safeValue(function () { return item.kind; }, "TextType.POINTTEXT")),
        color: rgbColor(item)
    };
}

function collectDynamicText(container, result) {
    for (var index = 0; index < container.layers.length; index++) {
        var layer = container.layers[index];
        if (layer.typename === "LayerSet") {
            collectDynamicText(layer, result);
            continue;
        }
        if (layer.kind !== LayerKind.TEXT) {
            continue;
        }

        var key = normalizedName(layer.name);
        if (DYNAMIC_FIELDS.hasOwnProperty(key)) {
            result.push(textLayerMetadata(layer, DYNAMIC_FIELDS[key]));
            layer.visible = false;
        }
    }
}

function collectWeddingTitle(container, result) {
    for (var index = 0; index < container.layers.length; index++) {
        var layer = container.layers[index];
        if (!layer.visible) {
            continue;
        }
        if (layer.typename === "LayerSet") {
            collectWeddingTitle(layer, result);
            continue;
        }
        var key = normalizedName(layer.name);
        if (layer.kind !== LayerKind.TEXT || (key !== "walimatulurus" && key !== "majlisperkahwinan")) {
            continue;
        }
        // CKN-003's JPG reference uses the later HandBoys title layer.
        // Keep one dynamic title when a master contains alternate copies.
        var existingIndex = -1;
        for (var fieldIndex = 0; fieldIndex < result.length; fieldIndex++) {
            if (result[fieldIndex].field === "card_title_malay") {
                existingIndex = fieldIndex;
            }
        }
        var title = textLayerMetadata(layer, "card_title_malay");
        if (existingIndex < 0) {
            result.push(title);
        } else {
            result[existingIndex] = title;
        }
        layer.visible = false;
    }
}

function appendCkm014TitleFallback(code, result) {
    if (code !== "CKM-014") {
        return;
    }
    for (var index = 0; index < result.length; index++) {
        if (result[index].field === "card_title_malay") {
            return;
        }
    }
    result.push({
        field: "card_title_malay",
        layer: "Walimatul Urus (dynamic title position)",
        left: 394,
        top: 190,
        right: 806,
        bottom: 270,
        x: 600,
        y: 270,
        boxWidth: null,
        boxHeight: null,
        font: "AgencyFB-Reg",
        fontSizePt: 21,
        tracking: 0,
        leadingPt: null,
        alignment: "Justification.CENTER",
        textType: "TextType.POINTTEXT",
        color: { red: 26.02294921875, green: 24.0774536132812, blue: 22.3965454101562 }
    });
}

function saveText(file, contents) {
    file.encoding = "UTF8";
    file.open("w");
    file.write(contents);
    file.close();
}

function findLayerByNormalizedName(container, expectedName) {
    for (var index = 0; index < container.layers.length; index++) {
        var layer = container.layers[index];
        if (normalizedName(layer.name) === expectedName) {
            return layer;
        }
        if (layer.typename === "LayerSet") {
            var nestedLayer = findLayerByNormalizedName(layer, expectedName);
            if (nestedLayer) {
                return nestedLayer;
            }
        }
    }
    return null;
}

function qrLocationMetadata(document) {
    var layer = findLayerByNormalizedName(document, "qrlocation");
    return layer ? boundsInPixels(layer) : null;
}

function exportCard(sourceFile, designOnlyFile, code, theme, face) {
    var sourceDocument = null;
    var artworkDocument = null;
    try {
        sourceDocument = app.open(sourceFile);
        var metadata = {
            designCode: code,
            theme: theme,
            face: face,
            width: sourceDocument.width.as("px"),
            height: sourceDocument.height.as("px"),
            resolution: sourceDocument.resolution,
            fields: []
        };

        if (face === "back") {
            metadata.qr = qrLocationMetadata(sourceDocument);
        }

        collectDynamicText(sourceDocument, metadata.fields);
        if (String(theme).toUpperCase() !== "AKIKAH" && face === "front") {
            collectWeddingTitle(sourceDocument, metadata.fields);
            appendCkm014TitleFallback(code, metadata.fields);
        }
        sourceDocument.close(SaveOptions.DONOTSAVECHANGES);
        sourceDocument = null;

        artworkDocument = app.open(designOnlyFile);
        collectDynamicText(artworkDocument, []);
        if (String(theme).toUpperCase() !== "AKIKAH" && face === "front") {
            collectWeddingTitle(artworkDocument, []);
        }
        var artworkWidth = artworkDocument.width.as("px");
        var artworkHeight = artworkDocument.height.as("px");
        if (artworkWidth !== metadata.width || artworkHeight !== metadata.height) {
            logFile.writeln("RESIZE TEMPLATE " + code + "-" + face + " from=" + artworkWidth + "x" + artworkHeight + " to=" + metadata.width + "x" + metadata.height);
            artworkDocument.resizeImage(UnitValue(metadata.width, "px"), UnitValue(metadata.height, "px"), metadata.resolution, ResampleMethod.BICUBICSHARPER);
        }

        if (artworkDocument.mode !== DocumentMode.RGB) {
            artworkDocument.changeMode(ChangeMode.RGB);
        }
        if (artworkDocument.width.as("px") > OUTPUT_WIDTH) {
            artworkDocument.resizeImage(UnitValue(OUTPUT_WIDTH, "px"), undefined, undefined, ResampleMethod.BICUBICSHARPER);
        }

        var outputStem = code + "-" + face;
        var jpegOptions = new JPEGSaveOptions();
        jpegOptions.quality = JPEG_QUALITY;
        jpegOptions.embedColorProfile = true;
        jpegOptions.formatOptions = FormatOptions.STANDARDBASELINE;
        artworkDocument.saveAs(new File(OUTPUT_ROOT.fsName + "/" + outputStem + ".jpg"), jpegOptions, true, Extension.LOWERCASE);
        saveText(new File(OUTPUT_ROOT.fsName + "/" + outputStem + ".json"), jsonValue(metadata));
        logFile.writeln("OK " + outputStem + " fields=" + metadata.fields.length + " template=" + designOnlyFile.name);
    } catch (error) {
        logFile.writeln("FAIL " + code + " " + face + " | " + error.message + " | line " + error.line);
    } finally {
        if (artworkDocument) {
            try {
                artworkDocument.close(SaveOptions.DONOTSAVECHANGES);
            } catch (artworkCloseError) {
                logFile.writeln("ARTWORK CLOSE FAIL " + code + " " + face + " | " + artworkCloseError.message);
            }
        }
        if (sourceDocument) {
            try {
                sourceDocument.close(SaveOptions.DONOTSAVECHANGES);
            } catch (sourceCloseError) {
                logFile.writeln("SOURCE CLOSE FAIL " + code + " " + face + " | " + sourceCloseError.message);
            }
        }
    }
}

function fileWithName(folder, expectedName) {
    var file = new File(folder.fsName + "/" + expectedName);
    return file.exists ? file : null;
}

var exportedDesigns = 0;
var themeFolders = MASTER_ROOT.getFiles(function (file) {
    return file instanceof Folder;
});

for (var themeIndex = 0; themeIndex < themeFolders.length; themeIndex++) {
    var themeFolder = themeFolders[themeIndex];
    var designFolders = themeFolder.getFiles(function (file) {
        return file instanceof Folder;
    });
    for (var designIndex = 0; designIndex < designFolders.length; designIndex++) {
        var designFolder = designFolders[designIndex];
        var code = designFolder.name.toUpperCase();
        if (ONLY_CODE && code !== ONLY_CODE) {
            continue;
        }
        var front = fileWithName(designFolder, "KAD DEPAN.psd");
        var back = fileWithName(designFolder, "KAD BELAKANG.psd");
        if (!front || !back) {
            logFile.writeln("SKIP " + code + " missing front/back PSD");
            continue;
        }

        var designOnlyFolder = new Folder(DESIGN_ONLY_ROOT.fsName + "/" + themeFolder.name + "/" + designFolder.name);
        var designOnlyFront = designOnlyFolder.exists ? fileWithName(designOnlyFolder, "KAD DEPAN.psd") : null;
        var designOnlyBack = designOnlyFolder.exists ? fileWithName(designOnlyFolder, "KAD BELAKANG.psd") : null;
        if (!designOnlyFront) {
            logFile.writeln("FALLBACK MASTER TEMPLATE " + code + " front");
            designOnlyFront = front;
        }
        if (!designOnlyBack) {
            logFile.writeln("FALLBACK MASTER TEMPLATE " + code + " back");
            designOnlyBack = back;
        }

        exportCard(front, designOnlyFront, code, themeFolder.name.toUpperCase(), "front");
        exportCard(back, designOnlyBack, code, themeFolder.name.toUpperCase(), "back");
        exportedDesigns++;
        if (exportedDesigns % 10 === 0) {
            logFile.writeln("PROGRESS designs=" + exportedDesigns);
        }
    }
}

logFile.writeln("Finished designs=" + exportedDesigns + " at " + new Date().toString());
logFile.close();
alert("MASTER preview export finished: " + exportedDesigns + " design codes.");
