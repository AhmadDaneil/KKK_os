import importlib.util
import struct
import tempfile
import unittest
from pathlib import Path


spec = importlib.util.spec_from_file_location("psd_font_audit", Path(__file__).parents[2] / "tools/audit_psd_preview_fonts.py")
audit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(audit)
builder_spec = importlib.util.spec_from_file_location("psd_font_builder", Path(__file__).parents[2] / "tools/build_psd_preview_fonts.py")
builder = importlib.util.module_from_spec(builder_spec)
builder_spec.loader.exec_module(builder)


def text_engine() -> bytes:
    return b"""<< /EngineDict <<
        /Editor << /Text (Hairi\r) >>
        /StyleRun <<
            /RunArray [
                << /StyleSheet << /StyleSheetData << /Font 1 /FontSize 30 >> >> >>
                << /StyleSheet << /StyleSheetData << /Font 2 >> >> >>
            ]
            /RunLengthArray [ 5 1 ]
        >>
    >> /ResourceDict << /FontSet [
        << /Name (UnusedFont) >> << /Name (Belladonia) >> << /Name (MyriadPro-Regular) >>
    ] >> >>"""


def layer(index: int, name: str, font: str = "", flags: int = 0, section=None) -> dict:
    return {"index": index, "name": name, "flags": flags, "opacity": 255, "section": section,
            "fonts": {font: 5} if font else {}, "runs": [], "rect": [0, 0, 30, 100]}


class PsdPreviewFontAuditTest(unittest.TestCase):
    def test_first_nostalgia_bunting_uses_its_hidden_variable_text_geometry(self):
        product = {"width": 1200, "height": 2400, "selected": {}, "layers": [{
            "name": "Walimatul Urus", "index": 4, "fonts": {"HandBoys": 13},
            "rect": [351, 392, 438, 817], "groups": [], "effective_visible": False,
            "runs": [{"text": "Walimatul Urus", "pixel_size": 77.55718425034458, "tracking": -30}],
        }, {
            "name": "hari", "index": 6, "fonts": {"MomsHand": 5},
            "rect": [895, 522, 942, 683], "groups": [], "effective_visible": False,
            "runs": [{"text": "SABTU", "pixel_size": 77.55224068047353}],
        }]}

        css, _, report = builder.build({"CKN-001": {"items": {"banting": product}}})

        title = next(field for field in report if field["field"] == "card_title_malay")
        self.assertEqual([351, 392, 438, 817], title["rect"])
        self.assertEqual("PSD HandBoys", title["family"])
        self.assertIn("font-size: 6.4630987cqw !important", css)

    def test_hidden_text_on_other_buntings_does_not_replace_visible_design(self):
        product = {"width": 1200, "height": 2400, "selected": {}, "layers": [{
            "name": "Walimatul Urus", "index": 4, "fonts": {"HandBoys": 13},
            "rect": [351, 392, 438, 817], "groups": [], "effective_visible": False,
            "runs": [{"text": "Walimatul Urus", "pixel_size": 77}],
        }]}

        _, _, report = builder.build({"CKN-002": {"items": {"banting": product}}})

        self.assertEqual([], report)

    def test_portrait_names_keep_master_boxes_with_uploaded_photo(self):
        def name(rect):
            return {"font": "ChopinScript", "layer": 1, "groups": [], "rect": rect,
                    "runs": [{"text": "Syafiq", "pixel_size": 100}]}

        product = {"width": 1000, "height": 1500, "selected": {
            "singkatanlelaki": name([300, 100, 450, 400]),
            "singkatanperempuan": name([310, 600, 470, 900]),
            "&": {"rect": [320, 465, 440, 535]},
        }}
        _, css, _ = builder.build({"CKP-001": {"items": {"kad depan": product, "banner": product}}})

        self.assertIn('[data-font-design-code="CKP-001"][data-design-artwork] .desa-card-custom-couple', css)
        self.assertIn('[data-font-design-code="CKP-001"][data-design-artwork] .desa-product-copy-couple', css)
        self.assertNotIn('[data-font-design-code="CKP-001"][data-design-artwork]:not(.has-customer-photo)', css)
        self.assertNotIn('[data-font-design-code="CKP-001"][data-design-artwork]:not(.has-live-customer-photo)', css)
        self.assertIn('left: 25% !important; top: 25% !important', css)
        self.assertIn('left: 75% !important; top: 26% !important', css)

    def test_portrait_stacked_names_stay_stacked_with_uploaded_photo(self):
        def name(rect):
            return {"font": "Baskerville-SemiBold", "layer": 1, "groups": [], "rect": rect,
                    "runs": [{"text": "Syafiq", "pixel_size": 90}]}

        product = {"width": 1000, "height": 1500, "selected": {
            "singkatanlelaki": name([100, 300, 200, 700]),
            "singkatanperempuan": name([220, 300, 320, 700]),
        }}
        _, css, _ = builder.build({"CKP-005": {"items": {"kad depan": product, "banner": product}}})

        self.assertNotIn('[data-font-design-code="CKP-005"].has-customer-photo', css)
        self.assertNotIn('[data-font-design-code="CKP-005"].has-live-customer-photo', css)
        self.assertIn('left: 50% !important; top: 10% !important', css)
        self.assertIn('left: 50% !important; top: 18% !important', css)

    def test_master_names_use_source_text_boxes_across_themes(self):
        selected = {
            "&": {"rect": [220, 470, 280, 530]},
            "singkatanlelaki": {"font": "Belladonia", "layer": 1, "groups": [],
                                   "rect": [200, 100, 300, 400],
                                   "runs": [{"text": "Syafiq", "pixel_size": 100}]},
            "singkatanperempuan": {"font": "Belladonia", "layer": 2, "groups": [],
                                      "rect": [210, 600, 310, 900],
                                      "runs": [{"text": "Awanis", "pixel_size": 100}]},
        }
        for code in ("CKM-900", "CKS-900", "CKI-900", "CKG-900", "CKN-900", "CKD-900"):
            with self.subTest(code=code):
                _, css, _ = builder.build({code: {"items": {"kad depan": {
                    "width": 1000, "height": 1000, "selected": selected}}}})
                groom = next(line for line in css.splitlines()
                             if f'[data-font-design-code="{code}"]' in line
                             and ".desa-card-custom-couple > span:first-child" in line)
                bride = next(line for line in css.splitlines()
                             if f'[data-font-design-code="{code}"]' in line
                             and ".desa-card-custom-couple > span:last-child" in line)
                self.assertIn("left: 25% !important", groom)
                self.assertIn("left: 75% !important", bride)
                self.assertIn("top: 25.5% !important", groom)
                self.assertIn("top: 25.5% !important", bride)

    def test_rasterized_nostalgia_bunting_uses_adjacent_master_text_layout(self):
        def source(rect, font="Belladonia"):
            return {"font": font, "layer": 1, "groups": [], "rect": rect,
                    "runs": [{"text": "Syafiq", "pixel_size": 120}]}

        original = {"width": 1200, "height": 2400, "selected": {"&": source([580, 510, 790, 690])}}
        reference = {"width": 1200, "height": 2400, "selected": {
            "singkatanlelaki": source([600, 170, 800, 550]),
            "singkatanperempuan": source([600, 600, 800, 1040]),
            "walimatul urus": source([350, 300, 450, 900], "HandBoys"),
        }}
        common, items, _ = builder.build({
            "CKN-001": {"items": {"banting": original}},
            "CKN-002": {"items": {"banting": reference}},
        })

        self.assertIn('data-font-design-code="CKN-001"] .desa-product-copy-kicker', common)
        self.assertIn('data-font-design-code="CKN-001"][data-design-artwork]', items)
        self.assertIn('left: 30% !important', items)

    def test_islamic_lower_name_crosses_ampersand_above_calendar(self):
        def name(rect):
            return {"font": "ChopinScript", "layer": 1, "groups": [], "rect": rect,
                    "runs": [{"text": "Syafiq", "pixel_size": 240}]}

        product = {"width": 1200, "height": 1800, "selected": {
            "&": {"rect": [898, 531, 1055, 674]},
            "singkatanlelaki": name([658, 310, 915, 885]),
            "singkatanperempuan": name([916, 243, 1170, 953]),
        }}
        _, css, _ = builder.build({"CKI-801": {"items": {"kad depan": product}}})
        groom = next(line for line in css.splitlines()
                     if '[data-font-design-code="CKI-801"][data-design-artwork]' in line
                     and ".desa-card-custom-couple > span:first-child" in line)
        bride = next(line for line in css.splitlines()
                     if '[data-font-design-code="CKI-801"][data-design-artwork]' in line
                     and ".desa-card-custom-couple > span:last-child" in line)
        self.assertIn("top: 43.694444% !important", groom)
        self.assertIn("top: 57.944444% !important", bride)
        self.assertIn("transform: translate(-50%, -50%) !important", bride)

    def test_horizontal_names_have_equal_clearance_from_ampersand(self):
        fields = {"groom_display": {"rect": [200, 100, 300, 400]},
                  "bride_display": {"rect": [210, 600, 310, 900]}}
        product = {"width": 1000, "selected": {"&": {"rect": [220, 470, 280, 530]}}}

        anchors = builder.horizontal_name_anchors(product, fields, "card-front")

        self.assertEqual([425, 575], [anchor["x"] for anchor in anchors])
        self.assertEqual([250, 250], [anchor["y"] for anchor in anchors])
        self.assertEqual([375, 375], [anchor["width"] for anchor in anchors])
        self.assertEqual(["right", "left"], [anchor["align"] for anchor in anchors])
        self.assertEqual(anchors, builder.horizontal_name_anchors(product, fields, "banner"))
        self.assertIsNone(builder.horizontal_name_anchors(product, fields, "wooden-hanger"))

        product["selected"]["&"]["rect"] = [220, 490, 280, 550]
        arch_anchors = builder.horizontal_name_anchors(product, fields, "banner", "CKA-001")
        self.assertEqual([425, 575], [anchor["x"] for anchor in arch_anchors])

    def test_stacked_names_keep_their_source_positions(self):
        fields = {"groom_display": {"rect": [100, 300, 200, 700]},
                  "bride_display": {"rect": [400, 300, 500, 700]}}
        product = {"width": 1000, "selected": {"&": {"rect": [250, 470, 310, 530]}}}

        self.assertIsNone(builder.horizontal_name_anchors(product, fields, "card-front"))

    def test_vertical_names_share_ampersand_axis_and_equal_clearance(self):
        fields = {"groom_display": {"rect": [100, 300, 200, 700]},
                  "bride_display": {"rect": [400, 320, 500, 680]}}
        product = {"width": 1000, "height": 1000,
                   "selected": {"&": {"rect": [250, 470, 310, 530]}}}

        anchors = builder.vertical_name_anchors(product, fields, "card-front")

        self.assertEqual([500, 500], [anchor["x"] for anchor in anchors])
        self.assertAlmostEqual(246.4, anchors[0]["y"])
        self.assertAlmostEqual(313.6, anchors[1]["y"])
        self.assertEqual(["bottom", "top"], [anchor["vertical_align"] for anchor in anchors])
        self.assertEqual(anchors[0]["width"], anchors[1]["width"])
        self.assertEqual(anchors, builder.vertical_name_anchors(product, fields, "banner"))
        self.assertIsNone(builder.vertical_name_anchors(product, fields, "wooden-hanger"))

    def test_vertical_fitting_reserves_space_for_the_date(self):
        fields = {"groom_display": {"rect": [100, 300, 200, 700]},
                  "bride_display": {"rect": [400, 320, 500, 680]},
                  "event_date": {"rect": [340, 300, 370, 700]}}
        product = {"width": 1000, "height": 1000,
                   "selected": {"&": {"rect": [250, 470, 310, 530]}}}

        anchors = builder.vertical_name_anchors(product, fields, "sticker")

        self.assertAlmostEqual(21.4, anchors[1]["height"])

    def test_cartoon_stacked_names_follow_master_text_boxes(self):
        fields = {"groom_display": {"rect": [100, 300, 200, 700]},
                  "bride_display": {"rect": [220, 320, 320, 680]}}
        product = {"width": 1000, "height": 1000,
                   "selected": {"&": {"rect": [150, 490, 270, 550]}}}

        anchors = builder.vertical_name_anchors(product, fields, "card-front", "CKC-001")

        self.assertEqual([500, 500], [anchor["x"] for anchor in anchors])
        self.assertEqual([200, 220], [anchor["y"] for anchor in anchors])
        self.assertEqual([100, 100], [anchor["height"] for anchor in anchors])
        self.assertEqual(["bottom", "top"], [anchor["vertical_align"] for anchor in anchors])

    def test_cartoon_script_size_matches_exported_master(self):
        def name(rect, font):
            return {"rect": rect, "font": font, "layer": 1, "groups": [],
                    "runs": [{"text": "Syafiq", "pixel_size": 100}]}

        front = {"width": 1000, "height": 1500, "selected": {
            "&": {"rect": [150, 490, 270, 550]},
            "singkatanlelaki": name([100, 300, 200, 700], "AmalfiCoast"),
            "singkatanperempuan": name([220, 320, 320, 680], "AmalfiCoast"),
        }}
        hanger = {"width": 1000, "height": 600, "selected": {
            "singkatanlelaki": name([100, 100, 220, 400], "WeddingnightRegular"),
            "singkatanperempuan": name([100, 600, 220, 900], "WeddingnightRegular"),
        }}
        _, css, _ = builder.build({"CKC-001": {"items": {
            "kad depan": front, "wooden hanger": hanger}}})

        front_rule = next(line for line in css.splitlines()
                          if '[data-font-design-code="CKC-001"] [data-preview-field="groom_display"]' in line
                          and "wedding-card-front" in line)
        hanger_rule = next(line for line in css.splitlines()
                           if '[data-font-design-code="CKC-001"] [data-preview-field="groom_display"]' in line
                           and 'wooden-hanger' in line)
        self.assertIn("--psd-font-size: 7.5; font-size: 7.5cqw", front_rule)
        self.assertIn("--psd-font-size: 10; font-size: 10cqw", hanger_rule)

    def test_arch_lower_name_uses_master_text_box_above_calendar(self):
        fields = {"groom_display": {"rect": [1069, 814, 1569, 1671]},
                  "bride_display": {"rect": [1613, 786, 2092, 1691]},
                  "event_date": {"rect": [2354, 765, 2421, 1375]}}
        product = {"width": 2480, "height": 3508,
                   "selected": {"&": {"rect": [1427, 1061, 1868, 1495]}}}

        anchors = builder.vertical_name_anchors(product, fields, "arrow-left", "CKA-001")

        self.assertEqual([1240.5, 1240.5], [anchor["x"] for anchor in anchors])
        self.assertEqual(1569, anchors[0]["y"])
        self.assertEqual(1613, anchors[1]["y"])
        self.assertAlmostEqual(479 * 0.85, anchors[1]["height"])
        self.assertLess(anchors[1]["y"] + anchors[1]["height"], fields["event_date"]["rect"][0])

    def test_rear_card_size_uses_its_own_source_scale(self):
        product = {"width": 1200, "selected": {"namaayah": {
            "runs": [{"text": "Father", "pixel_size": 48}]}}}

        _, css, _ = builder.build({"CKD-001": {"items": {"kad belakang": product}}})

        self.assertIn('[data-preview-field="father_name"] { font-size: 4cqw !important;', css)

    def test_source_font_size_includes_photoshop_transform(self):
        payload = struct.pack(">H6d", 1, 2, 0, 0, 3, 0, 0) + text_engine()

        result = audit.text_fonts(payload)

        self.assertEqual(90, result["runs"][0]["pixel_size"])

    def test_couple_uses_one_source_size_and_horizontal_baseline(self):
        records = [layer(0, "singkatanlelaki", "Belladonia"), layer(1, "singkatanperempuan", "Belladonia")]
        records[0]["runs"] = [{"text": "Syafiq", "pixel_size": 120}]
        records[1]["runs"] = [{"text": "Awanis", "pixel_size": 100}]
        records[0]["rect"] = [200, 100, 300, 400]
        records[1]["rect"] = [210, 600, 310, 900]
        audit.assign_visibility(records)
        selected, _ = audit.select_visible_fonts(records)

        _, css, _ = builder.build({"CKD-001": {"items": {"kad depan": {
            "width": 1000, "height": 1500, "selected": selected}}}})

        self.assertEqual(2, css.count("--psd-font-size: 10;"))
        self.assertEqual(2, css.count("top: 17% !important"))

    def test_uploaded_photo_places_stacked_names_side_by_side(self):
        stacked = [layer(0, "singkatanlelaki", "Belladonia"),
                   layer(1, "singkatanperempuan", "Belladonia")]
        stacked[0]["rect"] = [100, 300, 200, 700]
        stacked[1]["rect"] = [400, 300, 500, 700]
        horizontal = [layer(0, "singkatanlelaki", "Belladonia"),
                      layer(1, "singkatanperempuan", "Belladonia")]
        horizontal[0]["rect"] = [200, 100, 300, 400]
        horizontal[1]["rect"] = [210, 600, 310, 900]
        audit.assign_visibility(stacked)
        audit.assign_visibility(horizontal)
        stacked_fields, _ = audit.select_visible_fonts(stacked)
        horizontal_fields, _ = audit.select_visible_fonts(horizontal)

        _, css, _ = builder.build({
            "CKD-001": {"items": {
                "kad depan": {"width": 1000, "height": 1500, "selected": stacked_fields},
                "banner": {"width": 1000, "height": 500, "selected": stacked_fields},
            }},
            "CKD-002": {"items": {
                "banner": {"width": 1000, "height": 500, "selected": horizontal_fields},
            }},
        })

        self.assertIn('[data-font-design-code="CKD-001"].has-customer-photo .desa-card-custom-couple'
                      ' { display: grid !important; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr)', css)
        self.assertIn('[data-font-design-code="CKD-001"].has-live-customer-photo .desa-product-copy-couple'
                      ' { display: grid !important; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr)', css)
        self.assertNotIn('[data-font-design-code="CKD-002"].has-live-customer-photo .desa-product-copy-couple', css)
        self.assertIn('[data-font-design-code="CKD-001"][data-design-artwork]:not(.has-customer-photo)', css)

    def test_vip_card_uses_full_names_and_split_date_fields(self):
        names = {"font": "MonotypeCorsiva"}
        dates = {"font": "CenturyGothic"}

        fields = builder.fields_for_item({"namapengantinlelaki": names, "tarikhhari": dates,
                                         "bulan": dates}, "vip-card")

        self.assertIs(names, fields["groom_name"])
        self.assertIs(dates, fields["event_date_day"])
        self.assertIs(dates, fields["event_date_month_year"])
        self.assertNotIn("groom_display", fields)
        self.assertIn('[data-preview-field="groom_name"]', builder.field_selector("CKP-001", "vip-card", "groom_name"))

    def test_main_caption_is_preferred_to_a_different_template_caption(self):
        primary = {"font": "Montserrat-Medium"}
        template = {"font": "TimesNewRomanPSMT"}

        result = builder.fields_for_item({"majlis perkahwinan copy": primary, "ke majlis perkahwinan": template})

        self.assertIs(primary, result["card_title_malay"])

    def test_css_build_requires_review_of_mixed_font_names(self):
        product = {"selected": {}, "conflicts": [{"field": "singkatanlelaki", "reason": "mixed text fonts"}]}

        with self.assertRaisesRegex(ValueError, "Review mixed-font text"):
            builder.build({"CKG-001": {"items": {"banner": product}}})

    def test_only_approved_source_font_replacements_are_applied(self):
        self.assertEqual("Acardia-Regular", builder.resolve_font("Heartway"))
        self.assertEqual("GreatVibes-Regular", builder.resolve_font("BreathingPersonalUseOnly-Reg"))
        self.assertEqual("Belladonia", builder.resolve_font("Belladonia"))

    def test_regular_and_semibold_source_weights_are_preserved(self):
        self.assertEqual(500, builder.font_weight("MontserratRoman-Medium", []))
        self.assertEqual(600, builder.font_weight("Baskerville-SemiBold", []))
        self.assertEqual(700, builder.font_weight("MyriadPro-Bold", []))

    def test_banner_font_css_uses_the_selected_visible_layer(self):
        records = [layer(0, "singkatanlelaki", "Belladonia"),
                   layer(1, "singkatanlelaki", "AmalfiCoast", flags=2)]
        audit.assign_visibility(records)
        selected, _ = audit.select_visible_fonts(records)

        common, _, report = builder.build({"CKG-001": {"items": {"banner": {"selected": selected}}}})

        self.assertEqual("PSD Belladonia", report[0]["family"])
        self.assertIn('.desa-product-copy-couple > span:first-child { font-family: "PSD Belladonia"', common)

    def test_source_tracking_is_preserved_in_font_rules(self):
        record = layer(0, "singkatanlelaki", "Belladonia")
        record["runs"] = [{"text": "Syafiq", "tracking": -30}]
        audit.assign_visibility([record])
        selected, _ = audit.select_visible_fonts([record])

        common, _, report = builder.build({"CKG-001": {"items": {"banner": {"selected": selected}}}})

        self.assertEqual(-30, report[0]["tracking"])
        self.assertIn("letter-spacing: -0.03em", common)

    def test_hidden_duplicate_cannot_replace_visible_font(self):
        records = [layer(0, "singkatanlelaki", "Belladonia"), layer(1, "singkatanlelaki", "AmalfiCoast", flags=2)]

        audit.assign_visibility(records)
        selected, conflicts = audit.select_visible_fonts(records)

        self.assertEqual("Belladonia", selected["singkatanlelaki"]["font"])
        self.assertEqual([], conflicts)

    def test_off_canvas_copy_cannot_replace_visible_font(self):
        records = [layer(0, "singkatanlelaki", "Belladonia"), layer(1, "singkatanlelaki", "AmalfiCoast")]
        records[1]["rect"] = [200, 0, 230, 100]

        audit.assign_visibility(records, 100, 100)
        selected, conflicts = audit.select_visible_fonts(records)

        self.assertEqual("Belladonia", selected["singkatanlelaki"]["font"])
        self.assertFalse(records[1]["on_canvas"])
        self.assertEqual([], conflicts)

    def test_child_of_hidden_ancestor_is_not_selected(self):
        records = [layer(0, "divider", section=3), layer(1, "divider", section=3),
                   layer(2, "singkatanlelaki", "AmalfiCoast"), layer(3, "Inner", section=1),
                   layer(4, "Old copy", flags=2, section=1)]

        audit.assign_visibility(records)
        selected, conflicts = audit.select_visible_fonts(records)

        self.assertTrue(records[2]["own_visible"])
        self.assertFalse(records[2]["effective_visible"])
        self.assertEqual(["Old copy", "Inner"], records[2]["groups"])
        self.assertEqual({}, selected)

    def test_collapsed_visible_group_remains_visible(self):
        records = [layer(0, "divider", section=3), layer(1, "singkatanlelaki", "Belladonia"),
                   layer(2, "Collapsed group", section=2)]

        audit.assign_visibility(records)
        selected, _ = audit.select_visible_fonts(records)

        self.assertEqual("Belladonia", selected["singkatanlelaki"]["font"])

    def test_font_is_taken_from_text_run_not_first_font_resource(self):
        result = audit.text_fonts(text_engine())

        self.assertEqual({"Belladonia": 5}, result["fonts"])
        self.assertEqual("Hairi", result["runs"][0]["text"])

    def test_multiple_visible_copies_are_reported_for_review(self):
        records = [layer(0, "singkatanlelaki", "Belladonia"), layer(1, "singkatanlelaki", "AmalfiCoast")]

        audit.assign_visibility(records)
        selected, conflicts = audit.select_visible_fonts(records)

        self.assertEqual([0, 1], conflicts[0]["layers"])
        self.assertEqual("multiple visible text layers", conflicts[0]["reason"])
        self.assertEqual("AmalfiCoast", selected["singkatanlelaki"]["font"])

    def test_misnamed_ampersand_does_not_replace_date(self):
        records = [layer(0, "tarikh", "Montserrat-Medium"), layer(1, "tarikh", "Heartway")]
        records[0]["text"] = "20 DISEMBER 2025"
        records[1]["text"] = "&"

        audit.assign_visibility(records)
        selected, conflicts = audit.select_visible_fonts(records)

        self.assertEqual("Montserrat-Medium", selected["tarikh"]["font"])
        self.assertEqual([], conflicts)

    def test_mixed_visible_fonts_are_not_silently_reduced_to_one_font(self):
        record = layer(0, "singkatanlelaki", "Belladonia")
        record["fonts"]["AmalfiCoast"] = 3

        audit.assign_visibility([record])
        selected, conflicts = audit.select_visible_fonts([record])

        self.assertEqual({}, selected)
        self.assertEqual("mixed text fonts", conflicts[0]["reason"])

    def test_reads_text_layers_in_16_bit_layer_info(self):
        engine = text_engine()
        block = b"8BIMTySh" + struct.pack(">I", len(engine)) + engine + b"\x00" * (len(engine) & 1)
        value = b"singkatanlelaki"
        name = bytes([len(value)]) + value
        name += b"\x00" * ((-len(name)) % 4)
        extra = struct.pack(">II", 0, 0) + name + block
        record = struct.pack(">iiiiH", 0, 0, 30, 100, 0) + b"8BIMnorm\xff\x00\x00\x00" + struct.pack(">I", len(extra)) + extra
        payload = struct.pack(">h", 1) + record
        section = struct.pack(">II", 0, 0) + b"8BIMLr16" + struct.pack(">I", len(payload)) + payload
        header = b"8BPS" + struct.pack(">H", 1) + b"\x00" * 6 + struct.pack(">HIIHH", 3, 1800, 1200, 16, 3)
        data = header + struct.pack(">II", 0, 0) + struct.pack(">I", len(section)) + section
        with tempfile.TemporaryDirectory() as directory:
            path = Path(directory) / "front.psd"
            path.write_bytes(data)

            result = audit.inspect_psd(path)

        self.assertEqual("Belladonia", result["selected"]["singkatanlelaki"]["font"])


if __name__ == "__main__":
    unittest.main()
