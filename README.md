# Roto Remover
After Effects-style video background remover. Laravel 13 + Python AI (RobustVideoMatting ONNX CPU) + ffmpeg.

## Run
```sh
~/workspace/roto-remover/ai/.venv/bin/python ~/workspace/roto-remover/ai/service.py &
cd ~/workspace/roto-remover/web && ~/workspace/tools/php/php artisan serve --host=127.0.0.1 --port=8796
# open http://127.0.0.1:8796
```
## Works (verified 2026-12-19)
- Upload -> Object Matte / green-red brush prompts -> propagate -> refine sliders -> exports
  (transparent WebM, ProRes4444, PNG sequence zip, green MP4). Sample: 72 frames, hair/beard matte clean.
- Mobile touch editor: 1-finger brush with offset+loupe, 2-finger pinch zoom around pinch point + pan,
  2-finger tap undo, double-tap fit, coalesced events, smoothing, no page scroll.
- Multiple subjects UI, spill removal, background preview (checker/green/white/black/image).
## Honest limits
- SAM2 + BiRefNet checkpoints NOT bundled (torch/weights exceed this VM RAM); adapters detect them if added
  to ai/models/ (sam2.1_hiera_tiny.pt, birefnet-matting.onnx). Brush corrections currently propagate
  over the RVM matte with temporal decay — not SAM2 segmentation. Complex non-human subjects weaker.
- CPU speed ~1.3s/frame at 540p here; GPU VPS recommended for production.
- Live: https://roto-remover.onrender.com (Render free, 0.1 CPU/512MB — slow, sleeps when idle).
## Async jobs (2026-12-19 timeout fix)
- POST /process returns 202 + job id in <1s; AI service runs matte in a background
  single-worker queue, progress mirrored to storage/app/roto/<id>/job.json.
- GET /status/<id> polls progress %/stage/ETA; UI polls every 2.5s, resumes after reload
  (localStorage), download links appear when done. No long-held HTTP request.
- Defaults: max 720p, max 120 frames, all frames; UI options 480/720/1080p,
  frame cap, 12/8fps sampling. ProRes4444 opt-in (slow/huge). Exports default:
  transparent WebM (VP9 alpha, realtime deadline), green MP4, PNG sequence zip.
- Verified locally: start 0.4s; 72-frame clip progress 2->100% with ETA, done ~29s;
  WebM alpha confirmed via libvpx-vp9 decode (RGBA 0-255).
- Headless mobile screenshot QA blocked in VM; layout verified by code + HTTP flow test.
