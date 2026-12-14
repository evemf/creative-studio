import unittest
from pathlib import Path
from handler import validate,command,ENGINE
class Contract(unittest.TestCase):
    def test_request(self):
        p,s,i=validate({"engine":ENGINE,"prompt":"Ice rotates in glass","seed":123})
        self.assertEqual((p,s,i),("Ice rotates in glass",123,None))
    def test_invalid(self):
        for bad in [{"engine":"wan","prompt":"test","seed":1},{"engine":ENGINE,"prompt":"test","seed":True},{"engine":ENGINE,"prompt":"test","seed":0}]:
            with self.assertRaises(ValueError):validate(bad)
    def test_command(self):
        args=command(Path("/runtime/kandy"),"rtx-4090","--untrusted prompt",1,Path("/tmp/result.mp4"))
        self.assertEqual(args[-2:],["--","--untrusted prompt"])
        self.assertIn("lite-distill",args)
        with self.assertRaises(ValueError):command(Path("/runtime/kandy"),"bad","test",1,Path("/tmp/result.mp4"))
if __name__=="__main__":unittest.main()
