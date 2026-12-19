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
    public function process(Request $r){
        $r->validate(['video'=>'required|file|max:204800']);
        $id=Str::uuid()->toString();
        $dir=storage_path("app/roto/$id"); @mkdir($dir,0777,true);
        $video="$dir/input.".$r->file('video')->getClientOriginalExtension();
        $r->file('video')->move($dir,basename($video));
        $payload=['video'=>$video,'outdir'=>"$dir/out",
          'prompts'=>json_decode($r->input('prompts','[]'),true)?:[],
          'settings'=>json_decode($r->input('settings','{}'),true)?:[]];
        $res=Http::timeout(1800)->post('http://127.0.0.1:8795/matte',$payload);
        if(!$res->successful()) return response()->json(['error'=>$res->body()],500);
        $data=$res->json(); $links=[];
        foreach($data['exports'] as $name=>$path) $links[$name]=url("/download/$id/$name");
        return response()->json(['id'=>$id,'frames'=>$data['frames'],'fps'=>$data['fps'],'exports'=>$links,'engine'=>$data['engine']]);
    }
    public function download($id,$name){
        $path=storage_path("app/roto/$id/out/".basename($name));
        abort_unless(file_exists($path),404);
        return response()->download($path);
    }
}
