<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class RotoController extends Controller
{
    public function index(){ return view('editor'); }

    public function health(){
        try{ return response()->json(Http::timeout(5)->get('http://127.0.0.1:8795/health')->json()); }
        catch(\Throwable $e){ return response()->json(['rvm'=>false,'error'=>'AI service offline'],503); }
    }

    /** Start async job: returns in seconds, never waits for processing. */
    public function process(Request $r){
      try{
        // PHP drops the whole POST when it exceeds post_max_size: no file,
        // no fields. Detect that and answer JSON 413 instead of HTML.
        if(!$r->hasFile('video') && (int)$r->header('Content-Length') > 1024*1024)
            return response()->json(['error'=>'ভিডিওটা অনেক বড় — ২০০MB-এর নিচের ছোট ক্লিপ দাও'],413);
        $v = \Illuminate\Support\Facades\Validator::make($r->all(),
            ['video'=>'required|file|max:204800']); // 200 MB
        if($v->fails())
            return response()->json(['error'=>'ভিডিও পাওয়া যায়নি বা ২০০MB-এর বেশি বড় — ছোট ক্লিপ বাছো',
                'details'=>$v->errors()->all()],422);
        $id = Str::uuid()->toString();
        $dir = storage_path("app/roto/$id"); @mkdir($dir,0777,true);
        $ext = strtolower($r->file('video')->getClientOriginalExtension() ?: 'mp4');
        $video = "$dir/input.$ext";
        $r->file('video')->move($dir, basename($video));
        $settings = json_decode($r->input('settings','{}'),true) ?: [];
        // Safe defaults for weak free CPU: 480p, max 40 frames, 12 fps.
        $settings += ['max_height'=>480,'max_frames'=>40,'sample_fps'=>12];
        $payload = ['job_id'=>$id,'video'=>$video,'outdir'=>"$dir/out",
            'prompts'=>json_decode($r->input('prompts','[]'),true) ?: [],
            'settings'=>$settings];
        try{
            $res = Http::timeout(15)->post('http://127.0.0.1:8795/jobs',$payload);
        }catch(\Throwable $e){
            return response()->json(['error'=>'AI service offline — আবার চেষ্টা করো'],503);
        }
        if(!$res->successful()) return response()->json(['error'=>'AI সার্ভিসে সমস্যা — আবার চেষ্টা করো'],500);
        return response()->json(['id'=>$id,'job_id'=>$id,'status'=>'queued','progress'=>0,
            'status_url'=>url("/status/$id")],202);
      }catch(\Throwable $e){
        return response()->json(['error'=>'সার্ভারে সমস্যা হয়েছে — আবার চেষ্টা করো'],500);
      }
    }

    /** Short poll endpoint: progress %, stage, ETA; download links when done. */
    public function status($id){
        abort_unless(preg_match('/^[A-Za-z0-9\-]+$/',$id),404);
        $st = null;
        try{
            $res = Http::timeout(5)->get("http://127.0.0.1:8795/jobs/$id");
            if($res->successful()) $st = $res->json();
        }catch(\Throwable $e){ /* fall through to disk */ }
        if(!$st){ // AI restarted: progress was mirrored to disk
            $file = storage_path("app/roto/$id/job.json");
            if(file_exists($file)) $st = json_decode(file_get_contents($file),true);
        }
        if(!$st) return response()->json(['error'=>'job not found'],404);
        $out = ['id'=>$id,'status'=>$st['status'] ?? 'unknown',
            'progress'=>$st['progress'] ?? 0,'stage'=>$st['stage'] ?? '',
            'frames_done'=>$st['frames_done'] ?? null,
            'frames_total'=>$st['frames_total'] ?? null,
            'eta_seconds'=>$st['eta_seconds'] ?? null];
        if(($st['status'] ?? '') === 'error') $out['error'] = $st['error'] ?? 'processing failed';
        if(($st['status'] ?? '') === 'done' && !empty($st['result'])){
            $links = [];
            foreach(($st['result']['exports'] ?? []) as $name=>$path)
                $links[$name] = url("/download/$id/$name");
            $out += ['frames'=>$st['result']['frames'] ?? null,
                     'fps'=>$st['result']['fps'] ?? null,'exports'=>$links];
        }
        return response()->json($out);
    }

    public function download($id,$name){
        abort_unless(preg_match('/^[A-Za-z0-9\-]+$/',$id),404);
        $path = storage_path("app/roto/$id/out/".basename($name));
        abort_unless(file_exists($path),404);
        return response()->download($path);
    }
}
