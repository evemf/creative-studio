import pathlib
import subprocess
import tempfile
import unittest
from audio_io import normalize_pcm, pcm_duration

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
if __name__=="__main__":
    unittest.main()
