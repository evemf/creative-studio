"""Bounded FIFO wait for authenticated callers sharing the single CPU model slot."""
from collections import deque
from threading import Condition
from time import monotonic


class SpeechSlots:
    def __init__(self, slots=1, max_waiters=4):
        if slots < 1 or max_waiters < 0:
            raise ValueError("invalid speech capacity")
        self.capacity = slots
        self.available = slots
        self.max_waiters = max_waiters
        self.condition = Condition()
        self.waiters = deque()

    def acquire(self, wait_seconds=0):
        with self.condition:
            if self.available and not self.waiters:
                self.available -= 1
                return True
            if wait_seconds <= 0 or len(self.waiters) >= self.max_waiters:
                return False
            ticket = object()
            self.waiters.append(ticket)
            deadline = monotonic() + wait_seconds
            try:
                while not (self.available and self.waiters[0] is ticket):
                    remaining = deadline - monotonic()
                    if remaining <= 0:
                        return False
                    self.condition.wait(remaining)
                self.available -= 1
                self.waiters.popleft()
                self.condition.notify_all()
                return True
            finally:
                # A timed-out caller never leaves a ticket blocking the queue.
                if ticket in self.waiters:
                    self.waiters.remove(ticket)
                    self.condition.notify_all()

    def release(self):
        with self.condition:
            if self.available >= self.capacity:
                raise ValueError("speech slot released twice")
            self.available += 1
            self.condition.notify_all()
