import glob
import unittest
from catalan_pronunciation import respell


class RespellTest(unittest.TestCase):
    def test_learned_open_e(self):
        for src, dst in [("projecte", "projècte"), ("projectes", "projèctes"), ("objecte", "objècte"), ("efecte", "efècte"),
                         ("perfecta", "perfècta"), ("concepte", "concèpte"), ("recepta", "recèpta"), ("excepte", "excèpte"),
                         ("text", "tèxt"), ("context", "contèxt"), ("Projecte", "Projècte"), ("PROJECTE", "PROJÈCTE")]:
            self.assertEqual(respell(src), dst)

    def test_words_and_case(self):
        self.assertEqual(respell("Aquest cotxe és per a la festa."), "Aquést còtxe és per a la fèsta.")
        self.assertEqual(respell("AQUELLES pedres"), "AQUÉLLES pèdres")
        self.assertEqual(respell("Per ordre d'arribada"), "Per òrdre d'arribada")

    def test_unchanged(self):
        # Already correct in espeak-ng, other stress, or not a whole-word match.
        for w in ["resoldre", "resolució", "dissoldre", "projectar", "efectiu", "perfectament", "aquestes", "festival",
                  "Mercè", "Barcelona", "temps", "gent", "cotxera", "ordenar", "dialècte"]:
            self.assertEqual(respell(w), w, w)

    def test_idempotent(self):
        t = "Aquest projecte té un efecte perfecte en el text de la festa."
        self.assertEqual(respell(respell(t)), respell(t))

    def test_espeak_phonemes(self):
        """The deployed Catalan Piper voice now reads the corrected vowels (models volume required)."""
        paths = [f for f in glob.glob("/models/**/*upc_ona*.onnx", recursive=True)]
        if not paths:
            self.skipTest("Piper models not mounted")
        from piper import PiperVoice
        v = PiperVoice.load(paths[0])
        ph = lambda w: "".join("".join(s) for s in v.phonemize(respell(w)))
        expected = {"projecte": "ˈɛkt", "objecte": "ˈɛkt", "efecte": "ˈɛkt", "concepte": "ˈɛpt", "text": "ˈɛks",
                    "aquest": "ˈes", "aquell": "ˈeʎ", "cotxe": "ˈɔtʃ", "festa": "ˈɛst", "pedra": "ˈɛð", "ordre": "ˈɔr",
                    "resoldre": "əzˈɔld"}
        for word, fragment in expected.items():
            self.assertIn(fragment, ph(word).replace("ˈ", "ˈ"), f"{word}: {ph(word)}")


if __name__ == "__main__":
    unittest.main()
