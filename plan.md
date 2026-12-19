# Roto Remover — Plan
Stack: Laravel 13 (PHP 8.4) web + Python AI service (onnxruntime CPU) + ffmpeg.
Models: RobustVideoMatting mobilenetv3 ONNX (real, downloaded, recurrent temporal matte).
SAM2 / BiRefNet: adapter interfaces + checkpoint detection; not bundled (torch+weights > RAM/time here) — prompt refinement runs via seeded correction propagation over RVM matte. Honest status in /health and UI.
Editor: mobile-first canvas, 1-finger brush (offset+loupe), 2-finger pinch zoom around pinch point + pan, 2-finger tap undo, double-tap fit, coalesced events, stroke smoothing, touch-action:none.
Features: green/red brush, subjects, one-click Object Matte (RVM auto), Refine sliders (Feather/Contrast/Shift Edge/Reduce Chatter), spill removal, bg replace preview, exports WebM alpha / ProRes4444 / PNG seq zip / green MP4.
Verify: sample clip matte + exports ffprobe, mobile screenshot QA, Laravel routes test.
Scale path: queue jobs, GPU worker, SAM2.1 tiny + BiRefNet matting on VPS GPU.
