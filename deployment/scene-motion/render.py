"""CPU scene-layer extraction and rendering. Requires OpenCV and NumPy.
Masks are supplied by a segmentation engine or manually; no fake semantic labels.
"""
import cv2
import numpy as np
import math
import subprocess
import argparse
import json
from pathlib import Path

def render(image, masks, motions, output, seconds=5, fps=24):
    h,w=image.shape[:2]
    if not (64<=h<=1920 and 64<=w<=1920 and h%2==0 and w%2==0 and 1<=seconds<=15 and 12<=fps<=30):
        raise ValueError("Invalid dimensions or duration")
    if not 1<=len(masks)<=12 or len(masks)!=len(motions):
        raise ValueError("Invalid layers")
    union=np.zeros((h,w),np.uint8)
    layers=[]
    for mask,motion in zip(masks,motions):
        if mask.shape!=(h,w): raise ValueError("Mask dimensions")
        mask=np.uint8(mask>127)*255
        if not np.any(mask): raise ValueError("Empty mask")
        if np.any((union>0)&(mask>0)): raise ValueError("Overlapping masks")
        union=cv2.bitwise_or(union,mask)
        x,y,bw,bh=cv2.boundingRect(mask)
        alpha=cv2.GaussianBlur(mask.astype(np.float32)/255,(3,3),0)
        dx,dy,angle=[float(motion.get(k,0)) for k in ("dx","dy","angle")]
        if not all(math.isfinite(v) for v in (dx,dy,angle)) or abs(dx)>w*.15 or abs(dy)>h*.15 or abs(angle)>20:
            raise ValueError("Motion outside safe bounds")
        if dx or dy or angle:
            layers.append((mask.astype(np.float32)/255,(x+bw/2,y+bh/2),dx,dy,angle))
    if not layers: raise ValueError('No moving layers')
    moving=np.zeros((h,w),np.uint8)
    for alpha,*_ in layers: moving |= np.uint8(alpha*255)
    background=cv2.inpaint(image,moving,5,cv2.INPAINT_TELEA)
    writer=subprocess.Popen(['ffmpeg','-nostdin','-loglevel','error','-y','-f','rawvideo','-pix_fmt','bgr24','-s',f'{w}x{h}','-r',str(fps),'-i','pipe:0','-an','-c:v','libx264','-threads','2','-pix_fmt','yuv420p','-movflags','+faststart',str(output)],stdin=subprocess.PIPE)
    try:
        for i in range(round(seconds*fps)):
            phase=2*math.pi*i/(seconds*fps)
            frame=background.astype(np.float32)
            for alpha,center,dx,dy,angle in layers:
                t=math.sin(phase)
                matrix=cv2.getRotationMatrix2D(center,angle*t,1)
                matrix[:,2]+=[dx*t,dy*t]
                a=cv2.warpAffine(alpha,matrix,(w,h))
                rgb=cv2.warpAffine(image.astype(np.float32)*alpha[:,:,None],matrix,(w,h))
                frame=frame*(1-a[:,:,None])+rgb
            writer.stdin.write((image if i==0 else np.uint8(np.clip(frame,0,255))).tobytes())
    finally:
        writer.stdin.close()
        if writer.wait()!=0: raise RuntimeError('H264 encoding failed')

def main():
    p=argparse.ArgumentParser()
    p.add_argument("image");p.add_argument("manifest");p.add_argument("output")
    a=p.parse_args()
    image=cv2.imread(a.image)
    if image is None: raise ValueError("Invalid image")
    manifest=json.loads(Path(a.manifest).read_text())
    root=Path(a.manifest).resolve().parent
    paths=[(root / layer["mask"]).resolve() for layer in manifest["layers"]]
    if any(p.parent!=root for p in paths): raise ValueError("Invalid mask path")
    masks=[cv2.imread(str(p),0) for p in paths]
    if any(m is None for m in masks): raise ValueError("Missing mask")
    render(image,masks,manifest["layers"],a.output,manifest.get("seconds",5))
if __name__=="__main__": main()
