"""CPU-only contract tests for the non-generative retouch operation."""
import unittest
import numpy as np
from PIL import Image
from server import retouch

class RetouchTest(unittest.TestCase):
    def test_alpha_and_geometry(self):
        arr = np.zeros((96, 128, 4), dtype=np.uint8)
        arr[:, :, :3] = np.arange(128, dtype=np.uint8)[None, :, None] + 30
        arr[:, :, 3] = np.arange(128, dtype=np.uint8)[None, :] * 2
        result = np.asarray(retouch(Image.fromarray(arr)))
        self.assertEqual(result.shape, arr.shape)
        np.testing.assert_array_equal(result[:, :, 3], arr[:, :, 3])
        self.assertTrue(np.any(result[:, :, :3] != arr[:, :, :3]))

    def test_flat_unchanged(self):
        img = Image.new("RGBA", (80, 80), (51, 72, 93, 120))
        np.testing.assert_array_equal(np.asarray(retouch(img)), np.asarray(img))

    def test_bounds(self):
        self.assertEqual(retouch(Image.new("RGB", (2400, 1200))).size, (2048, 1024))

if __name__ == "__main__":
    unittest.main()
