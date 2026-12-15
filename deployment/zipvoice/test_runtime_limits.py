import os, pathlib, subprocess, sys, tempfile, unittest
from runtime_limits import memory_snapshot, memory_pressure, cpu_threads, run_bounded, MemoryPressure

class RuntimeLimitsTest(unittest.TestCase):
    def test_limits(self):
        with tempfile.TemporaryDirectory() as d:
            root=pathlib.Path(d)
            (root/"memory.max").write_text("1000")
            (root/"memory.current").write_text("950")
            (root/"memory.stat").write_text("inactive_file 100\n")
            (root/"cpu.max").write_text("200000 100000")
            self.assertEqual(memory_snapshot(root),{"working_bytes":850,"limit_bytes":1000})
            self.assertFalse(memory_pressure(root))
            self.assertLessEqual(cpu_threads(4,root),2)
            (root/"memory.current").write_text("1000")
            self.assertTrue(memory_pressure(root))
            with self.assertRaises(MemoryPressure):
                run_bounded([sys.executable,"-c","pass"],cwd=root,timeout=2,stderr=subprocess.DEVNULL,env=os.environ,root=root)
            (root/"memory.max").write_text("max")
            self.assertIsNone(memory_snapshot(root))
            self.assertFalse(memory_pressure(root))
            self.assertGreater(run_bounded([sys.executable,"-c","pass"],cwd=root,timeout=2,stderr=subprocess.DEVNULL,env=os.environ,root=root)["seconds"],0)
            with self.assertRaises(subprocess.TimeoutExpired):
                run_bounded([sys.executable,"-c","import time;time.sleep(10)"],cwd=root,timeout=.1,stderr=subprocess.DEVNULL,env=os.environ,root=root)
if __name__=="__main__":
    unittest.main()
