import importlib.util
import struct
import sys
import unittest
from pathlib import Path

TOOLS = Path(__file__).parents[2] / "tools"
sys.path.insert(0, str(TOOLS))
spec = importlib.util.spec_from_file_location("psd_preview_layout", TOOLS / "extract_psd_preview_layout.py")
layout = importlib.util.module_from_spec(spec)
spec.loader.exec_module(layout)


class PsdPreviewLayoutTest(unittest.TestCase):
    def test_bounds_preserve_off_canvas_coordinates_in_percent(self):
        result = layout.bounds((-20, 100, 180, 500), 1000, 800)

        self.assertEqual({"left": 100, "top": -20, "right": 500, "bottom": 180,
                          "width": 400, "height": 200}, result["px"])
        self.assertEqual({"left": 10, "top": -2.5, "right": 50, "bottom": 22.5,
                          "width": 40, "height": 25}, result["percent"])

    def test_text_metrics_include_transform_color_tracking_and_alignment(self):
        engine = b"""<< /EngineDict <<
            /Editor << /Text (Nama) >>
            /StyleRun << /RunArray [ << /StyleSheet << /StyleSheetData <<
                /Font 0 /FontSize 40 /Tracking 100 /AutoLeading false /Leading 30
                /HorizontalScale 1 /VerticalScale 1
                /FillColor << /Type 1 /Values [1 .5 0 .25] >>
            >> >> >> ] /RunLengthArray [4] >>
            /ParagraphRun << /RunArray [ << /ParagraphSheet << /Properties <<
                /Justification 2 /AutoLeading 1.2
            >> >> >> ] /RunLengthArray [4] >>
            /Rendered << /Shapes << /Children [ << /ShapeType 0 >> ] >> >>
        >> /ResourceDict << /FontSet [ << /Name (Example-Regular) >> ] >> >>"""
        data = b"\x00\x01" + struct.pack(">6d", 2, 0, 0, 2, 100, 200) + engine

        result = layout.text_details(data, 300, None)

        self.assertEqual([2, 0, 0, 2, 100, 200], result["transform"])
        self.assertEqual("center", result["paragraphs"][0]["alignment"])
        run = result["runs"][0]
        self.assertEqual("Example-Regular", run["fontPostScript"])
        self.assertEqual(80, run["fontSizePx"])
        self.assertEqual(19.2, run["fontSizePt"])
        self.assertEqual(60, run["lineHeightPx"])
        self.assertEqual(0.1, run["letterSpacingEm"])
        self.assertEqual("#800040", run["fill"]["hex"])


if __name__ == "__main__":
    unittest.main()
