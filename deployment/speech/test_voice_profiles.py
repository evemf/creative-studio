import unittest
from voice_profiles import ACTIVE, BASELINE, PROFILES, profile_for, spoken_text, synthesis_options


class VoiceProfilesTest(unittest.TestCase):
    def test_baseline_and_other_languages(self):
        for voice in ("es-dave", "es-sharvard-f", "en-lj", "en-joe"):
            self.assertEqual(profile_for(voice), BASELINE)
            self.assertEqual(synthesis_options(voice, 1.25, 1), {"length_scale": 0.8, "speaker_id": 1})
        self.assertEqual(set(ACTIVE), {"ca-ona", "ca-pau"})
        self.assertTrue(all(name in PROFILES for name in ACTIVE.values()), "active profiles must exist")

    def test_profile_never_changes_meaning_or_voice(self):
        p = PROFILES["catalan-clear-v1"]
        self.assertEqual(spoken_text("L’Ona i en Pau: la il·lusio\u0301, 21,3 €.", p),
                         "L'Ona i en Pau: la il·lusió, 21,3 €.")
        old = ACTIVE["ca-pau"]
        ona_before = profile_for("ca-ona")
        try:
            ACTIVE["ca-pau"] = p.name
            self.assertEqual(profile_for("ca-pau"), p)
            self.assertAlmostEqual(synthesis_options("ca-pau", 1.2)["length_scale"], 1.06 / 1.2)
            self.assertEqual(synthesis_options("ca-pau", 1.0)["noise_w_scale"], 0.3)
            self.assertEqual(profile_for("ca-ona"), ona_before)
        finally:
            ACTIVE["ca-pau"] = old


if __name__ == "__main__":
    unittest.main()
