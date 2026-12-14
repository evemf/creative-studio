import unittest
from handler import validate, ENGINE
class Contract(unittest.TestCase):
    def test_exact_input(self):
        self.assertEqual(validate({"engine":ENGINE,"clip":"YQ==","audio":"Yg=="}),(b"a",b"b"))
    def test_untrusted_fields(self):
        for v in [{"engine":ENGINE,"clip":"!","audio":"Yg=="},{"engine":ENGINE,"clip":"YQ==","audio":"Yg==","url":"https://example.com"}]:
            with self.assertRaises(ValueError):validate(v)
if __name__=="__main__":unittest.main()
