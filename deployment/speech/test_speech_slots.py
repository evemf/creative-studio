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
        src = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "server.py")).read()
        calls = [n for n in ast.walk(ast.parse(src)) if isinstance(n, ast.Call)
                 and isinstance(n.func, ast.Attribute) and n.func.attr in ("acquire", "release")
                 and isinstance(n.func.value, ast.Name) and n.func.value.id == "SLOTS"]
        self.assertTrue(calls)
        for call in calls:
            if call.func.attr == "acquire":
                self.assertLessEqual({k.arg for k in call.keywords}, allowed, ast.unparse(call))
                self.assertLessEqual(len(call.args), 1, ast.unparse(call))


if __name__ == "__main__":
    unittest.main()
