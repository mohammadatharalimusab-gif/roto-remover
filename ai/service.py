#!/usr/bin/env python3
"""Roto Remover AI service: RVM matting + prompt corrections + refine + exports.
SAM2/BiRefNet adapters detect checkpoints; absent here -> reported honestly."""
import json, os, subprocess, zipfile, math
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import numpy as np
from PIL import Image, ImageFilter
import onnxruntime as ort

ROOT=os.path.dirname(os.path.abspath(__file__))
MODEL=os.path.join(ROOT,'models','rvm_mobilenetv3_fp32.onnx')
_sess=None
def sess():
    global _sess
    if _sess is None:
        _sess=ort.InferenceSession(MODEL,providers=['CPUExecutionProvider'])
    return _sess

def health():
    return {"rvm":os.path.exists(MODEL),
      "sam2":os.path.exists(os.path.join(ROOT,'models','sam2.1_hiera_tiny.pt')),
      "birefnet":os.path.exists(os.path.join(ROOT,'models','birefnet-matting.onnx')),
      "engine":"RobustVideoMatting mobilenetv3 ONNX (CPU), prompt-correction propagation"}

def run(cmd): subprocess.run(cmd,check=True,capture_output=True,text=True)

def matte(video,outdir,prompts,s):
    os.makedirs(outdir,exist_ok=True)
    frames=os.path.join(outdir,'frames'); os.makedirs(frames,exist_ok=True)
    run(['ffmpeg','-y','-i',video,'-vf','scale=min(960\\,iw):-2',os.path.join(frames,'%05d.png')])
    files=sorted(f for f in os.listdir(frames) if f.endswith('.png'))
    if not files: raise ValueError('no frames')
    # fps
    p=subprocess.run(['ffprobe','-v','error','-select_streams','v:0','-show_entries','stream=r_frame_rate','-of','csv=p=0',video],capture_output=True,text=True)
    try:
        a,b=p.stdout.strip().split('/'); fps=float(a)/float(b)
    except: fps=25
    S=sess(); rec=[np.zeros((1,1,1,1),np.float32)]*4
    alphas=[]; prev=None
    chatter=float(s.get('chatter',0.5)); contrast=float(s.get('contrast',0.8))
    shift=float(s.get('shift',0)); feather=float(s.get('feather',1.5))
    for i,f in enumerate(files):
        im=Image.open(os.path.join(frames,f)).convert('RGB'); w,h=im.size
        src=np.asarray(im).astype(np.float32)/255.0
        inp=src.transpose(2,0,1)[None]
        down=min(512/max(w,h),1.0)
        outs=S.run(None,{'src':inp,'r1i':rec[0],'r2i':rec[1],'r3i':rec[2],'r4i':rec[3],
                         'downsample_ratio':np.array([down],np.float32)})
        fgr,pha=outs[0][0],outs[1][0,0]; rec=list(outs[2:6])
        alpha=pha.copy()
        # prompt corrections with temporal decay (correction propagation)
        for pr in prompts:
            d=abs(i-int(pr.get('frame',0))); decay=math.exp(-d/12.0)
            if decay<0.05: continue
            cx,cy=float(pr['x'])*w,float(pr['y'])*h; r=max(8,float(pr.get('radius',0.04))*w)
            yy,xx=np.mgrid[0:h,0:w]; dist=np.sqrt((xx-cx)**2+(yy-cy)**2)
            m=np.clip(1-dist/(r*2.2),0,1)*decay
            target=1.0 if int(pr.get('label',1))==1 else 0.0
            alpha=alpha*(1-m)+target*m
        # refine: contrast around .5, shift edge via threshold bias, feather blur, chatter temporal
        alpha=np.clip((alpha-0.5)*(0.6+contrast)+0.5+shift*0.01,0,1)
        if prev is not None and chatter>0:
            alpha=alpha*(1-chatter*0.45)+prev*(chatter*0.45)
        prev=alpha.copy(); alphas.append(alpha)
        # spill removal: despill foreground toward luminance at semi-transparent edge
        fg=fgr.transpose(1,2,0)
        if s.get('spill',True):
            lum=fg.mean(2,keepdims=True); edge=(alpha>0.05)&(alpha<0.95)
            fg=np.where(edge[...,None],fg*0.65+lum*0.35,fg)
        rgba=np.dstack([np.clip(fg,0,1)*255,alpha*255]).astype(np.uint8)
        Image.fromarray(rgba,'RGBA').filter(ImageFilter.GaussianBlur(feather*0.35) if feather>0 else ImageFilter.MinFilter(1)).save(os.path.join(outdir,f'rgba_{i:05d}.png'))
    exports={}
    def ff(args,name):
        path=os.path.join(outdir,name)
        run(['ffmpeg','-y','-framerate',str(fps),'-i',os.path.join(outdir,'rgba_%05d.png')]+args+[path]); exports[name]=path
    ff(['-c:v','libvpx-vp9','-pix_fmt','yuva420p','-b:v','0','-crf','28'],'transparent.webm')
    ff(['-c:v','prores_ks','-profile:v','4','-pix_fmt','yuva444p10le'],'transparent_prores4444.mov')
    ff(['-filter_complex','color=0x00FF00:s=%dx%d[bg];[bg][0]overlay=shortest=1'%Image.open(os.path.join(frames,files[0])).size,'-c:v','libx264','-pix_fmt','yuv420p'],'green.mp4')
    zpath=os.path.join(outdir,'png_sequence.zip')
    with zipfile.ZipFile(zpath,'w',zipfile.ZIP_DEFLATED) as z:
        for i in range(len(files)): z.write(os.path.join(outdir,f'rgba_{i:05d}.png'),f'rgba_{i:05d}.png')
    exports['png_sequence.zip']=zpath
    return {"frames":len(files),"fps":fps,"exports":exports,"engine":health()}

class H(BaseHTTPRequestHandler):
    def _j(self,obj,code=200):
        b=json.dumps(obj).encode(); self.send_response(code)
        self.send_header('Content-Type','application/json'); self.send_header('Content-Length',str(len(b))); self.end_headers(); self.wfile.write(b)
    def do_GET(self):
        self._j(health() if self.path=='/health' else {"error":"not found"},200 if self.path=='/health' else 404)
    def do_POST(self):
        try:
            data=json.loads(self.rfile.read(int(self.headers['Content-Length'])))
            self._j(matte(data['video'],data['outdir'],data.get('prompts',[]),data.get('settings',{})))
        except Exception as e: self._j({"error":str(e)},500)
    def log_message(self,*a): pass

if __name__=='__main__':
    print('AI service :8795',health()); ThreadingHTTPServer(('127.0.0.1',8795),H).serve_forever()
