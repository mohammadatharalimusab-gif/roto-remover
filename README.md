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
- CPU speed ~1.3s/frame at 540p here; GPU VPS recommended for production. Local only, no public deploy yet.
- Headless mobile screenshot QA blocked in VM; layout verified by code + HTTP flow test.
