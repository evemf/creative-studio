import threading
import time
import unittest
from speech_slots import SpeechSlots


class SpeechSlotsTest(unittest.TestCase):
    def wait_count(self, slots, count):
        deadline = time.monotonic() + 2
        while time.monotonic() < deadline:
            with slots.condition:
                if len(slots.waiters) == count:
                    return
            time.sleep(.005)
        self.fail("queue did not reach expected size")

    def test_fifo_for_two_environments_and_nonblocking_callers(self):
        slots = SpeechSlots(1, 2)
        self.assertTrue(slots.acquire())
        order = []

        def job(name):
            if slots.acquire(2):
                order.append(name)
                slots.release()

        first = threading.Thread(target=job, args=("dev",))
        second = threading.Thread(target=job, args=("prod",))
        first.start()
        self.wait_count(slots, 1)
        second.start()
        self.wait_count(slots, 2)
        self.assertFalse(slots.acquire())
        self.assertFalse(slots.acquire(.01))  # bounded queue
        slots.release()
        first.join(3)
        second.join(3)
        self.assertEqual(order, ["dev", "prod"])
        self.assertEqual(slots.available, 1)

    def test_timeout_removes_ticket(self):
        slots = SpeechSlots(1)
        self.assertTrue(slots.acquire())
        self.assertFalse(slots.acquire(.01))
        self.assertEqual(len(slots.waiters), 0)
        slots.release()
        self.assertTrue(slots.acquire())
        slots.release()

    def test_server_calls_match_signature(self):
        # Regression: /transcribe called acquire(blocking=False) -> TypeError at runtime.
        import ast, inspect, os
        allowed = set(inspect.signature(SpeechSlots.acquire).parameters) - {"self"}
        from pathlib import Path
        src = (Path(__file__).parent / "server.py").read_text()
        calls = [n for n in ast.walk(ast.parse(src)) if isinstance(n, ast.Call)
                 and isinstance(n.func, ast.Attribute) and n.func.attr in ("acquire", "release")
                 and isinstance(n.func.value, ast.Name) and n.func.value.id == "SLOTS"]
        self.assertTrue(calls)
        for call in calls:
            if call.func.attr == "acquire":
                self.assertLessEqual({k.arg for k in call.keywords}, allowed, ast.unparse(call))
                self.assertLessEqual(len(call.args), 1, ast.unparse(call))

    def test_numpy_is_imported_at_module_scope(self):
        # The offline suite has no speech runtime dependencies. Check the source
        # contract here; the separate real-engine container suite executes TTS.
        import ast
        from pathlib import Path
        tree = ast.parse((Path(__file__).parent / "server.py").read_text())
        self.assertTrue(any(isinstance(node, ast.Import) and any(
            alias.name == "numpy" and alias.asname == "np" for alias in node.names
        ) for node in tree.body), "TTS requires a module-scope NumPy alias")

    def test_tts_numpy_available(self):
        import importlib.util
        if any(importlib.util.find_spec(m) is None for m in ("fastapi", "pydantic", "numpy", "multipart")):
            self.skipTest("Full speech runtime is tested in the speech container workflow")
        import server
        import numpy
        self.assertIs(server.np, numpy)
        from unittest.mock import patch
        import numpy as np
        samples = np.full(22050, 1000, dtype="<i2")
        samples[-1102:] = 0
        with patch.object(server, "TOKEN", "t" * 40), \
             patch.object(server, "uses_matxa", return_value=True), \
             patch.object(server, "matxa_pcm", return_value=samples.tobytes()):
            result = server.tts(server.TtsRequest(text="Bon dia. Bona nit.", language="ca", voice="ca-ona", quality_check=False), "Bearer " + "t" * 40)
        self.assertEqual(len(result["segments"]), 2)
        self.assertGreater(result["segments"][1]["start"], result["segments"][0]["end"])
        self.assertGreater(result["segments"][0]["end"], 0)

if __name__ == "__main__":
    unittest.main()
