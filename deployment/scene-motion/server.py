"""Private, authenticated scene processor. One inference at a time."""
import os
os.environ.setdefault("OPENCV_IO_MAX_IMAGE_PIXELS","4194304")
import base64
import binascii
import hmac
import json
import tempfile
import threading
from pathlib import Path
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import cv2
import numpy as np
from segment import segment
from render import render

TOKEN=os.environ.get("SCENE_MOTION_TOKEN","")
MAX_BODY=24*1024*1024
MAX_VIDEO=32*1024*1024
generator=None
busy=threading.Lock()

def decode(value,gray=False):
    if not isinstance(value,str): raise ValueError("Invalid image")
    raw=base64.b64decode(value,validate=True)
    if len(raw)>12*1024*1024: raise ValueError("Image too large")
    im=cv2.imdecode(np.frombuffer(raw,np.uint8),cv2.IMREAD_GRAYSCALE if gray else cv2.IMREAD_COLOR | cv2.IMREAD_IGNORE_ORIENTATION)
    if im is None or min(im.shape[:2])<64 or max(im.shape[:2])>1920: raise ValueError("Invalid dimensions")
    return im

def png(im):
    ok,data=cv2.imencode(".png",im)
    if not ok: raise RuntimeError("PNG encoding failed")
    return base64.b64encode(data).decode("ascii")

def process(path,payload):
    global generator
    image=decode(payload["image"])
    h,w=image.shape[:2]
    if path=="/segment":
        if generator is None:
            from sam2.build_sam import build_sam2
            from sam2.automatic_mask_generator import SAM2AutomaticMaskGenerator
            model=build_sam2("configs/sam2.1/sam2.1_hiera_t.yaml","/models/sam2.1_hiera_tiny.pt",device="cpu",apply_postprocessing=False)
            generator=SAM2AutomaticMaskGenerator(model,points_per_side=16,points_per_batch=8)
        masks=segment(image,generator)
        return {"engine":"sam2.1-tiny","width":w,"height":h,"layers":[{"mask":png(m),"bbox":list(cv2.boundingRect(m))} for m in masks]}
    if path=="/manual":
        x,y,bw,bh=map(int,payload["bbox"])
        if not (0<=x<w and 0<=y<h and 1<=bw<=w-x and 1<=bh<=h-y): raise ValueError("Invalid rectangle")
        m=np.zeros((h,w),np.uint8)
        m[y:y+bh,x:x+bw]=255
        return {"engine":"manual","width":w,"height":h,"layers":[{"mask":png(m),"bbox":[x,y,bw,bh]}]}
    if path=="/cutout":
        mask=decode(payload["mask"],True)
        if mask.shape!=(h,w) or not np.any(mask>127): raise ValueError("Invalid mask")
        rgba=cv2.cvtColor(image,cv2.COLOR_BGR2BGRA)
        rgba[:,:,3]=np.uint8(mask>127)*255
        rgba[mask<=127,:3]=0
        x,y,bw,bh=cv2.boundingRect(rgba[:,:,3])
        return {"image":png(rgba[y:y+bh,x:x+bw])}
    if path=="/neural-reference":
        layers=payload["layers"]
        if not isinstance(layers,list) or not 1<=len(layers)<=12: raise ValueError("Invalid layers")
        union=np.zeros((h,w),np.uint8)
        for layer in layers:
            m=decode(layer["mask"],True)
            if m.shape!=(h,w): raise ValueError("Mask dimensions")
            union |= np.uint8(m>127)*255
        if not union.any(): raise ValueError("Empty mask")
        margin=max(4,round(min(h,w)*.025))
        region=cv2.dilate(union,cv2.getStructuringElement(cv2.MORPH_ELLIPSE,(2*margin+1,2*margin+1)))
        # ComfyUI LoadImage mask is 1-alpha. Preserve RGB and encode editable region in alpha.
        rgba=cv2.cvtColor(image,cv2.COLOR_BGR2BGRA)
        rgba[:,:,3]=255-region
        tw,th=int(payload["width"]),int(payload["height"])
        if not (256<=tw<=1024 and 256<=th<=1024 and tw%16==0 and th%16==0):
            raise ValueError("Invalid neural dimensions")
        # Fit the whole source into the model canvas; never crop off selected objects.
        scale=min(tw/w,th/h)
        nw,nh=max(1,round(w*scale)),max(1,round(h*scale))
        fitted=cv2.resize(rgba,(nw,nh),interpolation=cv2.INTER_AREA if scale<1 else cv2.INTER_LINEAR)
        left,top=(tw-nw)//2,(th-nh)//2
        canvas=np.zeros((th,tw,4),np.uint8)
        canvas[:,:,3]=255
        canvas[top:top+nh,left:left+nw]=fitted
        return {"reference":png(canvas)}
    if path=="/render":
        layers=payload["layers"]
        if not isinstance(layers,list) or not 1<=len(layers)<=12: raise ValueError("Invalid layers")
        masks=[decode(l["mask"],True) for l in layers]
        seconds=int(payload.get("seconds",5))
        if not 1<=seconds<=8: raise ValueError("Invalid duration")
        # Even dimensions for H264; retain all source pixels except final odd row/column.
        image=image[:h-h%2,:w-w%2]
        if any(m.shape!=(h,w) for m in masks): raise ValueError("Mask dimensions")
        masks=[m[:h-h%2,:w-w%2] for m in masks]
        with tempfile.TemporaryDirectory() as d:
            output=Path(d)/"scene.mp4"
            render(image,masks,layers,output,seconds,24)
            if output.stat().st_size>MAX_VIDEO: raise ValueError("Video too large")
            return {"engine":"opencv-affine","neural":False,"video":base64.b64encode(output.read_bytes()).decode("ascii")}
    raise ValueError("Unknown operation")

class Handler(BaseHTTPRequestHandler):
    def setup(self):
        super().setup()
        self.connection.settimeout(30)
    def reply(self,status,data):
        body=json.dumps(data).encode()
        self.send_response(status)
        self.send_header("Content-Type","application/json")
        self.send_header("Content-Length",str(len(body)))
        self.end_headers()
        self.wfile.write(body)
    def authorized(self):
        return len(TOKEN)>=32 and hmac.compare_digest(self.headers.get("Authorization",""),"Bearer "+TOKEN)
    def do_GET(self):
        if not self.authorized(): return self.reply(403,{"error":"Forbidden"})
        if self.path!="/health": return self.reply(404,{"error":"Not found"})
        self.reply(200,{"service":"scene-motion","checkpoint_present":Path("/models/sam2.1_hiera_tiny.pt").is_file(),"model_loaded":generator is not None})
    def do_POST(self):
        if not self.authorized(): return self.reply(403,{"error":"Forbidden"})
        if self.path not in ("/segment","/render","/manual","/neural-reference","/cutout"): return self.reply(404,{"error":"Not found"})
        try:
            n=int(self.headers.get("Content-Length","0"))
            if not 0<n<=MAX_BODY: return self.reply(413,{"error":"Request size"})
            payload=json.loads(self.rfile.read(n))
            if not busy.acquire(blocking=False): return self.reply(503,{"error":"Engine busy"})
            try:
                result=process(self.path,payload)
            finally:
                busy.release()
        except (ValueError,TypeError,KeyError,AttributeError,binascii.Error,cv2.error):
            return self.reply(400,{"error":"Invalid scene or mask"})
        except Exception as exc:
            print("Scene processing failed:",type(exc).__name__,flush=True)
            return self.reply(503,{"error":"Scene engine unavailable"})
        self.reply(200,result)

if __name__=="__main__":
    if len(TOKEN)<32: raise RuntimeError("SCENE_MOTION_TOKEN required")
    cv2.setNumThreads(2)
    ThreadingHTTPServer(("0.0.0.0",7860),Handler).serve_forever()
