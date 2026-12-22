"""Offline regression tests for scene motion; no model downloads."""
import unittest
import tempfile
from pathlib import Path
import cv2
import numpy as np
from render import render
from segment import segment

class SceneTests(unittest.TestCase):
    def setUp(self):
        self.image=np.zeros((64,64,3),np.uint8)
        self.mask=np.zeros((64,64),np.uint8)
        self.mask[20:40,20:40]=255
        self.image[self.mask>0]=(0,0,255)
    def test_segmentation(self):
        mask=self.mask>0
        class Generator:
            def generate(self,image):
                return [dict(segmentation=mask,predicted_iou=.9,stability_score=.9)]*2
        self.assertEqual(len(segment(self.image,Generator())),1)
    def test_static_rejected(self):
        with self.assertRaises(ValueError):
            render(self.image,[self.mask],[{}],"unused.mp4")
    def test_video(self):
        with tempfile.TemporaryDirectory() as d:
            p=Path(d)/"out.mp4"
            render(self.image,[self.mask],[dict(dx=8)],p,seconds=1,fps=12)
            cap=cv2.VideoCapture(str(p))
            try:
                self.assertEqual(int(cap.get(cv2.CAP_PROP_FRAME_COUNT)),12)
                ok,first=cap.read()
                self.assertTrue(ok)
                self.assertLess(np.abs(first.astype(float)-self.image).mean(),8)
                for _ in range(3): ok,frame=cap.read()
                self.assertTrue(ok)
                self.assertGreater(np.abs(frame.astype(float)-first).mean(),2)
            finally: cap.release()

if __name__=="__main__": unittest.main()
