#!/usr/bin/env python3
"""Roto Remover AI service: async jobs (background thread + progress file),
RVM matting + prompt corrections + refine + exports.
POST /jobs -> {job_id} immediately; GET /jobs/<id> -> progress/result.
SAM2/BiRefNet adapters detect checkpoints; absent -> reported honestly."""
import json, os, subprocess, zipfile, math, threading, time, uuid, queue
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
import numpy as np
from PIL import Image, ImageFilter
import onnxruntime as ort

ROOT = os.path.dirname(os.path.abspath(__file__))
MODEL = os.path.join(ROOT, 'models', 'rvm_mobilenetv3_fp32.onnx')
_sess = None
_sess_lock = threading.Lock()
_jobs = {}            # id -> status dict (also mirrored to <outdir>/../job.json)
_jobs_lock = threading.Lock()
_queue = queue.Queue()  # single worker: Render free has 512MB RAM, never run 2 mattes at once


def sess():
    global _sess
    with _sess_lock:
        if _sess is None:
            opts = ort.SessionOptions()
            opts.intra_op_num_threads = max(1, (os.cpu_count() or 2) // 2)
            _sess = ort.InferenceSession(MODEL, sess_options=opts,
                                         providers=['CPUExecutionProvider'])
    return _sess


def health():
    return {"rvm": os.path.exists(MODEL),
            "sam2": os.path.exists(os.path.join(ROOT, 'models', 'sam2.1_hiera_tiny.pt')),
            "birefnet": os.path.exists(os.path.join(ROOT, 'models', 'birefnet-matting.onnx')),
            "engine": "RobustVideoMatting mobilenetv3 ONNX (CPU), async jobs, prompt-correction propagation",
            "queued": _queue.qsize()}


def run(cmd):
    subprocess.run(cmd, check=True, capture_output=True, text=True)


def set_job(jid, outdir, **kw):
    with _jobs_lock:
        st = _jobs.setdefault(jid, {"job_id": jid})
        st.update(kw)
        snapshot = dict(st)
    try:
        path = os.path.join(os.path.dirname(os.path.abspath(outdir)), 'job.json')
        tmp = path + '.tmp'
        with open(tmp, 'w') as f:
            json.dump(snapshot, f)
        os.replace(tmp, path)
    except Exception:
        pass
    return snapshot


def matte(jid, video, outdir, prompts, s):
    """Chunked processing; progress 0-100 written after every chunk."""
    def prog(pct, stage, **kw):
        set_job(jid, outdir, status='running', progress=int(pct), stage=stage, **kw)

    os.makedirs(outdir, exist_ok=True)
    frames = os.path.join(outdir, 'frames')
    os.makedirs(frames, exist_ok=True)
    for f in os.listdir(frames):
        os.remove(os.path.join(frames, f))

    max_h = int(s.get('max_height', 720) or 720)
    max_h = max(240, min(max_h, 1080))
    max_w = int(max_h * 16 / 9)
    max_frames = int(s.get('max_frames', 120) or 120)
    max_frames = max(10, min(max_frames, 900))
    sample_fps = float(s.get('sample_fps', 0) or 0)

    prog(2, 'extracting frames')
    vf = []
    if sample_fps > 0:
        vf.append(f'fps={sample_fps}')
    vf.append(f"scale='min({max_w},iw)':'min({max_h},ih)':force_original_aspect_ratio=decrease:force_divisible_by=2")
    run(['ffmpeg', '-y', '-i', video, '-vf', ','.join(vf),
         '-frames:v', str(max_frames), os.path.join(frames, '%05d.png')])
    files = sorted(f for f in os.listdir(frames) if f.endswith('.png'))
    if not files:
        raise ValueError('no frames extracted (unsupported video?)')

    p = subprocess.run(['ffprobe', '-v', 'error', '-select_streams', 'v:0',
                        '-show_entries', 'stream=r_frame_rate', '-of', 'csv=p=0', video],
                       capture_output=True, text=True)
    try:
        a, b = p.stdout.strip().split('/')
        fps = float(a) / float(b)
    except Exception:
        fps = 25
    if sample_fps > 0:
        fps = sample_fps
    fps = max(1.0, min(fps, 60.0))

    S = sess()
    rec = [np.zeros((1, 1, 1, 1), np.float32)] * 4
    prev = None
    chatter = float(s.get('chatter', 0.5)); contrast = float(s.get('contrast', 0.8))
    shift = float(s.get('shift', 0)); feather = float(s.get('feather', 1.5))
    total = len(files)
    t0 = time.time()
    CHUNK = 5
    for start in range(0, total, CHUNK):
        for i in range(start, min(start + CHUNK, total)):
            f = files[i]
            im = Image.open(os.path.join(frames, f)).convert('RGB')
            w, h = im.size
            src = np.asarray(im).astype(np.float32) / 255.0
            inp = src.transpose(2, 0, 1)[None]
            down = min(512 / max(w, h), 1.0)
            outs = S.run(None, {'src': inp, 'r1i': rec[0], 'r2i': rec[1], 'r3i': rec[2],
                                'r4i': rec[3], 'downsample_ratio': np.array([down], np.float32)})
            fgr, pha = outs[0][0], outs[1][0, 0]
            rec = list(outs[2:6])
            alpha = pha.copy()
            for pr in prompts:  # prompt corrections, bounding box only (fast + low RAM)
                d = abs(i - int(pr.get('frame', 0)))
                decay = math.exp(-d / 12.0)
                if decay < 0.05:
                    continue
                cx, cy = float(pr['x']) * w, float(pr['y']) * h
                r = max(8.0, float(pr.get('radius', 0.04)) * w)
                x0, x1 = max(0, int(cx - r * 2.2)), min(w, int(cx + r * 2.2) + 1)
                y0, y1 = max(0, int(cy - r * 2.2)), min(h, int(cy + r * 2.2) + 1)
                if x1 <= x0 or y1 <= y0:
                    continue
                yy, xx = np.mgrid[y0:y1, x0:x1]
                dist = np.sqrt((xx - cx) ** 2 + (yy - cy) ** 2)
                m = np.clip(1 - dist / (r * 2.2), 0, 1) * decay
                target = 1.0 if int(pr.get('label', 1)) == 1 else 0.0
                alpha[y0:y1, x0:x1] = alpha[y0:y1, x0:x1] * (1 - m) + target * m
            alpha = np.clip((alpha - 0.5) * (0.6 + contrast) + 0.5 + shift * 0.01, 0, 1)
            if prev is not None and chatter > 0:
                alpha = alpha * (1 - chatter * 0.45) + prev * (chatter * 0.45)
            prev = alpha.copy()
            fg = fgr.transpose(1, 2, 0)
            if s.get('spill', True):
                lum = fg.mean(2, keepdims=True)
                edge = (alpha > 0.05) & (alpha < 0.95)
                fg = np.where(edge[..., None], fg * 0.65 + lum * 0.35, fg)
            rgba = np.dstack([np.clip(fg, 0, 1) * 255, alpha * 255]).astype(np.uint8)
            img = Image.fromarray(rgba, 'RGBA')
            if feather > 0:
                img = img.filter(ImageFilter.GaussianBlur(feather * 0.35))
            img.save(os.path.join(outdir, f'rgba_{i:05d}.png'))
        done = min(start + CHUNK, total)
        elapsed = time.time() - t0
        eta = int(elapsed / done * (total - done)) if done else None
        prog(5 + 70 * done / total, f'matting frame {done}/{total}',
             frames_done=done, frames_total=total, eta_seconds=eta)

    exports = {}
    def ff(args, name):
        path = os.path.join(outdir, name)
        run(['ffmpeg', '-y', '-framerate', str(fps),
             '-i', os.path.join(outdir, 'rgba_%05d.png')] + args + [path])
        exports[name] = path

    prog(78, 'encoding transparent WebM')
    ff(['-c:v', 'libvpx-vp9', '-pix_fmt', 'yuva420p', '-b:v', '0', '-crf', '30',
        '-deadline', 'realtime', '-cpu-used', '8', '-row-mt', '1'], 'transparent.webm')
    prog(88, 'encoding green-screen MP4')
    size = Image.open(os.path.join(frames, files[0])).size
    ff(['-filter_complex',
        'color=0x00FF00:s=%dx%d[bg];[bg][0]overlay=shortest=1' % size,
        '-c:v', 'libx264', '-preset', 'veryfast', '-pix_fmt', 'yuv420p'], 'green.mp4')
    if s.get('prores'):
        prog(93, 'encoding ProRes 4444')
        ff(['-c:v', 'prores_ks', '-profile:v', '4', '-pix_fmt', 'yuva444p10le'],
           'transparent_prores4444.mov')
    prog(96, 'zipping PNG sequence')
    zpath = os.path.join(outdir, 'png_sequence.zip')
    with zipfile.ZipFile(zpath, 'w', zipfile.ZIP_DEFLATED) as z:
        for i in range(total):
            z.write(os.path.join(outdir, f'rgba_{i:05d}.png'), f'rgba_{i:05d}.png')
    exports['png_sequence.zip'] = zpath
    return {"frames": total, "fps": fps, "exports": exports, "engine": health(),
            "max_height": max_h, "max_frames": max_frames, "sample_fps": sample_fps}


def worker():
    while True:
        jid, video, outdir, prompts, settings = _queue.get()
        try:
            set_job(jid, outdir, status='running', progress=1, stage='starting')
            result = matte(jid, video, outdir, prompts, settings)
            set_job(jid, outdir, status='done', progress=100, stage='done', result=result)
        except Exception as e:
            set_job(jid, outdir, status='error', progress=100, stage='error', error=str(e))
        finally:
            _queue.task_done()


threading.Thread(target=worker, daemon=True).start()


class H(BaseHTTPRequestHandler):
    def _j(self, obj, code=200):
        b = json.dumps(obj).encode()
        self.send_response(code)
        self.send_header('Content-Type', 'application/json')
        self.send_header('Content-Length', str(len(b)))
        self.end_headers()
        self.wfile.write(b)

    def do_GET(self):
        if self.path == '/health':
            self._j(health())
        elif self.path.startswith('/jobs/'):
            jid = self.path.split('/jobs/', 1)[1].strip('/')
            with _jobs_lock:
                st = _jobs.get(jid)
            self._j(st if st else {"error": "job not found"}, 200 if st else 404)
        else:
            self._j({"error": "not found"}, 404)

    def do_POST(self):
        try:
            data = json.loads(self.rfile.read(int(self.headers['Content-Length'])))
            if self.path in ('/jobs', '/matte'):  # /matte kept as alias, now async too
                jid = data.get('job_id') or uuid.uuid4().hex
                outdir = data['outdir']
                set_job(jid, outdir, status='queued', progress=0,
                        stage='queued (waiting for worker)')
                _queue.put((jid, data['video'], outdir,
                            data.get('prompts', []), data.get('settings', {})))
                self._j({"job_id": jid, "status": "queued", "progress": 0}, 202)
            else:
                self._j({"error": "not found"}, 404)
        except Exception as e:
            self._j({"error": str(e)}, 500)

    def log_message(self, *a):
        pass


if __name__ == '__main__':
    print('AI service :8795', health())
    ThreadingHTTPServer(('127.0.0.1', 8795), H).serve_forever()
