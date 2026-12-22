import pathlib
import struct
import wave
import subprocess
import tempfile
import unittest
from audio_io import normalize_pcm, pcm_duration, reference_quality

class AudioIOTest(unittest.TestCase):
    def test_float_wav_conversion(self):
        with tempfile.TemporaryDirectory() as d:
            root=pathlib.Path(d)
            source=root/"float.wav"; out=root/"pcm.wav"
            subprocess.run(["ffmpeg","-nostdin","-v","error","-y","-f","lavfi","-i","sine=frequency=440:duration=1","-c:a","pcm_f32le",str(source)],check=True)
            normalize_pcm(source,out,2)
            self.assertAlmostEqual(pcm_duration(out,True),1,places=2)
    def test_missing_and_silent_audio(self):
        with tempfile.TemporaryDirectory() as d:
            root=pathlib.Path(d)
            with self.assertRaises(ValueError):
                normalize_pcm(root/"missing.wav",root/"out.wav",2)
            silent=root/"silent.wav"; out=root/"out.wav"
            subprocess.run(["ffmpeg","-nostdin","-v","error","-y","-f","lavfi","-i","anullsrc=r=24000:cl=mono","-t","1",str(silent)],check=True)
            normalize_pcm(silent,out,2)
            with self.assertRaises(ValueError):
                pcm_duration(out,True)
    def test_reference_quality(self):
        with tempfile.TemporaryDirectory() as d:
            path=pathlib.Path(d)/"reference.wav"
            for amplitude, expected_clip in [(0, 0), (4096, 0), (32767, 1)]:
                with wave.open(str(path), "wb") as w:
                    w.setparams((1, 2, 24000, 0, "NONE", "not compressed"))
                    w.writeframes(struct.pack("<hh", amplitude, -amplitude)*12000)
                quality=reference_quality(path)
                self.assertEqual(quality["clipped_fraction"], expected_clip)
                if amplitude == 0:
                    self.assertLess(quality["rms_dbfs"], -50)
                elif amplitude == 4096:
                    self.assertAlmostEqual(quality["rms_dbfs"], -18.06, places=2)

if __name__=="__main__":
    unittest.main()
