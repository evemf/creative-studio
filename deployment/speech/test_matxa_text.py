"""Matxa-TTS frontend and engine switch, without the model: python -m unittest test_matxa_text"""
import os
import unittest

import matxa_text
import models


class MatxaText(unittest.TestCase):
    def test_ids_interspersed_and_known(self):
        ids = matxa_text.to_ids("La il·lusió de l’Anna.")
        self.assertEqual(ids[0::2], [0] * (len(ids) // 2 + 1))
        self.assertTrue(all(isinstance(i, int) and i > 0 for i in ids[1::2]))

    def test_numbers_are_spoken(self):
        spoken = matxa_text.cleaners.catalan_text("Tinc 3 gats i 12 gossos.")
        self.assertIn("tres", spoken)
        self.assertIn("dotze", spoken)

    def test_engine_switch(self):
        saved = {k: os.environ.get(k) for k in ("CATALAN_ENGINE", "MATXA_VOICES")}
        try:
            for k in saved:
                os.environ.pop(k, None)
            self.assertEqual(models.catalan_engine("ca-pau"), "matxa")
            self.assertEqual(models.catalan_engine("ca-ona"), "matxa")
            self.assertEqual(models.catalan_engine("es-dave"), "piper")
            os.environ["MATXA_VOICES"] = "ca-pau"  # rollback for Ona only
            self.assertEqual(models.catalan_engine("ca-ona"), "piper")
            os.environ["MATXA_VOICES"] = "ca-ona,ca-pau"
            self.assertEqual(models.catalan_engine("ca-ona"), "matxa")
            os.environ["CATALAN_ENGINE"] = "piper"
            self.assertEqual(models.catalan_engine("ca-pau"), "piper")
        finally:
            for k, v in saved.items():
                if v is None:
                    os.environ.pop(k, None)
                else:
                    os.environ[k] = v

    def test_only_commercial_central_model_pinned(self):
        self.assertIn("ca-central-graphemes", models.MATXA["url"])
        self.assertEqual(set(models.MATXA["speakers"]), {"ca-ona", "ca-pau"})


if __name__ == "__main__":
    unittest.main()
