"""Automatic instance masks using SAM 2, with no network download at runtime."""
import argparse
import json
from pathlib import Path
import cv2
import numpy as np

def segment(image, generator, limit=12):
    h,w=image.shape[:2]
    occupied=np.zeros((h,w),bool)
    results=[]
    candidates=generator.generate(cv2.cvtColor(image,cv2.COLOR_BGR2RGB))
    for c in sorted(candidates,key=lambda c:c["predicted_iou"]*c["stability_score"],reverse=True):
        m=np.asarray(c["segmentation"],dtype=bool)
        if m.shape!=(h,w): continue
        area=int(m.sum())
        if not .003*h*w<=area<=.45*h*w: continue
        if (m&occupied).sum()>.1*area: continue
        m=m&~occupied
        occupied|=m
        results.append(m.astype(np.uint8)*255)
        if len(results)>=limit: break
    return results

def main():
    p=argparse.ArgumentParser()
    p.add_argument("image");p.add_argument("directory");p.add_argument("--checkpoint",required=True);p.add_argument("--config",default="configs/sam2.1/sam2.1_hiera_t.yaml")
    a=p.parse_args()
    from sam2.build_sam import build_sam2
    from sam2.automatic_mask_generator import SAM2AutomaticMaskGenerator
    image=cv2.imread(a.image)
    if image is None or max(image.shape[:2])>1920: raise ValueError("Invalid image dimensions")
    model=build_sam2(a.config,a.checkpoint,device="cpu",apply_postprocessing=False)
    masks=segment(image,SAM2AutomaticMaskGenerator(model,points_per_side=16))
    if not masks: raise RuntimeError("No usable masks")
    out=Path(a.directory);out.mkdir(parents=True,exist_ok=True)
    layers=[]
    for i,m in enumerate(masks):
        name=f"mask-{i}.png"
        if not cv2.imwrite(str(out/name),m): raise RuntimeError("Mask write failed")
        layers.append({"mask":name,"bbox":list(cv2.boundingRect(m)),"dx":0,"dy":0,"angle":0})
    (out/"manifest.json").write_text(json.dumps({"layers":layers,"seconds":5}))
if __name__=="__main__": main()
