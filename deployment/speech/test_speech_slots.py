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

if __name__ == "__main__":
    unittest.main()
