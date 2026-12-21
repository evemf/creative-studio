"""Contract tests with real FFmpeg and synthetic audio, without running a model."""
import base64
import io
import pathlib
import subprocess
import tempfile
import unittest
import wave
from unittest.mock import patch

from fastapi.testclient import TestClient
import server


class CloneContractTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        root = pathlib.Path(self.temp.name)
        self.ref = root / "reference.wav"
        self.float_audio = root / "float.wav"
        self.silent = root / "silent.wav"
        for path, codec, source in (
            (self.ref, "pcm_s16le", "sine=frequency=440:duration=2"),
            (self.float_audio, "pcm_f32le", "sine=frequency=330:duration=2"),
            (self.silent, "pcm_s16le", "anullsrc=r=24000:cl=mono"),
        ):
            subprocess.run(
                ["ffmpeg", "-v", "error", "-f", "lavfi", "-i", source,
                 "-t", "2", "-c:a", codec, str(path)], check=True
            )
        self.client = TestClient(server.app)
        self.token = "t" * 40
        for name, value in (("TOKEN", self.token), ("ready", lambda: True),
                            ("memory_pressure", lambda: False)):
            p = patch.object(server, name, value)
            p.start()
            self.addCleanup(p.stop)

    def clone(self, reference=None, authorized=True):
        return self.client.post(
            "/clone", data={"text": "Bon dia, com esteu?", "prompt_text": "Hola a tothom"},
            files={"file": ("reference.wav", (reference or self.ref).read_bytes(), "audio/wav")},
            headers={"Authorization": "Bearer " + self.token} if authorized else {},
        )

    def fake_inference(self, source):
        def run(cmd, **kwargs):
            if source is not None:
                out = pathlib.Path(cmd[cmd.index("--res-wav-path") + 1])
                out.write_bytes(source.read_bytes())
            return {"seconds": 1.0, "peak_bytes": None}
        return run

    def test_float_output_is_normalized_and_playable(self):
        with patch.object(server, "run_bounded", self.fake_inference(self.float_audio)):
            r = self.clone()
        self.assertEqual(r.status_code, 200, r.text)
        data = r.json()
        self.assertEqual(data["model"], "ebellob/ZipVoice-CA")
        self.assertAlmostEqual(data["duration"], 2.0, places=2)
        with wave.open(io.BytesIO(base64.b64decode(data["audio_b64"]))) as output:
            self.assertEqual((output.getnchannels(), output.getsampwidth(), output.getframerate()), (1, 2, 24000))
            self.assertTrue(any(output.readframes(output.getnframes())))

    def test_missing_and_silent_output_are_service_failures(self):
        for source, code in ((None, "inference_output_missing"), (self.silent, "output_audio_invalid")):
            with self.subTest(code=code), patch.object(server, "run_bounded", self.fake_inference(source)):
                r = self.clone()
                self.assertEqual(r.status_code, 502)
                self.assertEqual(r.json()["detail"], code)
        # Failure must not occupy the only inference slot.
        with patch.object(server, "run_bounded", self.fake_inference(self.float_audio)):
            self.assertEqual(self.clone().status_code, 200)

    def test_reference_near_upstream_batch_limit_is_rejected_before_inference(self):
        long_ref = pathlib.Path(self.temp.name) / "too-long.wav"
        subprocess.run(["ffmpeg", "-v", "error", "-f", "lavfi", "-i", "sine=frequency=440:duration=24.9",
                        "-ar", "24000", "-c:a", "pcm_s16le", str(long_ref)], check=True)
        with patch.object(server, "run_bounded") as inference:
            r = self.clone(long_ref)
            self.assertEqual(r.status_code, 422)
            self.assertEqual(r.json()["detail"], "reference duration must be 1–20 seconds")
            inference.assert_not_called()

    def test_silent_reference_and_missing_token_never_run_inference(self):
        with patch.object(server, "run_bounded") as inference:
            self.assertEqual(self.clone(authorized=False).status_code, 401)
            r = self.clone(self.silent)
            self.assertEqual(r.status_code, 422)
            self.assertEqual(r.json()["detail"], "reference_audio_invalid")
            inference.assert_not_called()


if __name__ == "__main__":
    unittest.main()
