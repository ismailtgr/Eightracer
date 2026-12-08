<?php
namespace App\Services\Beasiswa;
use App\Models\BasisDataBeasiswa;
use App\Models\StudyTracer;
use App\Models\AlumniProgress;
use App\Models\SchoolScholarshipObservation;
use App\Services\School\LocalExampleRecords;
use App\Services\School\SchoolScholarshipAnalytics;
class StudentScholarshipCatalog {
 public function program(BasisDataBeasiswa $program, bool $detail=false, int $recipientPage=1):array {
  $url=$program->link_pendaftaran;
  $parts=is_string($url)?parse_url($url):false;
  if(!$parts||!in_array($parts['scheme']??'', ['http','https'],true)||isset($parts['user'])||isset($parts['pass']))$url=null;
  $data=['id'=>$program->id,'name'=>$program->nama_beasiswa,'provider'=>$program->penyelenggara,
   'description'=>filled($program->deskripsi)?strip_tags($program->deskripsi):null,'level'=>$program->jenjang,
   'opens'=>$program->tanggal_buka?->toDateString(),'closes'=>$program->tanggal_tutup?->toDateString(),
   'period'=>$program->periode_apply,'duration'=>$program->durasi===null?null:(float)$program->durasi,
   'durationUnit'=>$program->satuan_durasi,'registrationUrl'=>$url];
  $officialSources=$program->official_policy['sources']??[];
  $programKey=preg_replace('/[^a-z0-9]+/u','',mb_strtolower(trim($program->nama_beasiswa)));
  $isBinusMentor=str_contains($programKey,'binus')&&(str_contains($programKey,'mentor')||str_contains($programKey,'dutabinusian'));
  $curatedLinks=[
   'hainanprovincialgovernmentscholarshiphgs'=>['url'=>'https://muhn.edu.cn/gjxy/info/1452/30214.htm','authority'=>'Hainan Medical University — ketentuan beasiswa HGS'],
   'hainanprovincialgovernmentinternationalscholarshiphgs'=>['url'=>'https://muhn.edu.cn/gjxy/info/1452/30214.htm','authority'=>'Hainan Medical University — ketentuan beasiswa HGS'],
   'dutbgischolarship'=>['url'=>'https://sie.dlut.edu.cn/info/3841/21601.htm','authority'=>'Dalian University of Technology — program DUT-BGI'],
   'beasiswaugo'=>['url'=>'https://u-goscholar.id/','authority'=>'U-Go Scholarship — situs resmi program'],
   'paragoncorpscholarshipprogram'=>['url'=>'https://www.paragon-innovation.com/scholarship','authority'=>'ParagonCorp — situs resmi program beasiswa'],
   'beasiswaunggulan'=>['url'=>'https://beasiswaunggulan.kemendikdasmen.go.id/faq/','authority'=>'Puslapdik Kemendikdasmen — FAQ resmi Beasiswa Unggulan'],
  ];
  if($isBinusMentor||isset($curatedLinks[$programKey])){
   $officialSources=[$isBinusMentor?['url'=>'https://support.binus.ac.id/446-142914/','authority'=>'BINUS Support — Beasiswa Duta Binusian (Mentor/Tutor)']:$curatedLinks[$programKey]];
   // BINUS confirms enrollment through an announcement inside BINUSMAYA, not a public application URL.
   if($isBinusMentor)$data['registrationUrl']=null;
  }
  $data['officialSources']=collect($officialSources)->map(function($source){
   if(!is_array($source))return null;
   $sourceUrl=$source['url']??null;$parts=is_string($sourceUrl)?parse_url($sourceUrl):false;
   if(!$parts||!in_array($parts['scheme']??'', ['http','https'],true)||isset($parts['user'])||isset($parts['pass']))return null;
   $label=trim((string)($source['authority']??''));
   return ['label'=>$label!==''?$label:'Sumber resmi penyelenggara','url'=>$sourceUrl];
  })->filter(fn($source)=>!preg_match('/data sekolah|spreadsheet|google sheets/iu',$source['label']))->unique('url')->take(1)->values()->all();
  if($detail) {
   $data['criteria']=$program->kriteriaKelayakanBeasiswa->map(fn($c)=>['name'=>$c->nama_kriteria,'operator'=>$c->operator,'required'=>$c->nilai_kriteria])->values()->all();
   $data['recipients']=$this->recipients($program,$recipientPage);
  }
  return $data;
 }
 private function key(string $name):string {
  $token=preg_replace('/[\s\/-]+/u','',mb_strtoupper(trim($name)));
  return in_array($token,['KIP','KIPK','KIPKIPK'],true)?'kip':mb_strtolower(trim(preg_replace('/\s+/u',' ',$name)));
 }
 private function recipients(BasisDataBeasiswa $program,int $page=1):array {
  // Student pages may show scholarship recipient facts from the school record.
  // Keep sample accounts out and return only the alumni fields rendered by the UI.
  $admissions=StudyTracer::where('status_penerimaan','diterima')
   ->whereHas('siswa',fn($q)=>LocalExampleRecords::exclude($q))
   ->with(['siswa:id,nama_lengkap,tahun_lulus','perguruanTinggi:id,nama_pt'])
   ->select(['id','siswa_id','perguruan_tinggi_id','program_studi'])->get()->keyBy('id');
  $key=$this->key($program->nama_beasiswa);$status=[];
  $progress=AlumniProgress::whereIn('study_tracer_id',$admissions->keys())->where('is_current',true)
   ->with(['alumniProgressBeasiswa'=>fn($q)=>$q->orderByDesc('id')])->orderByRaw('tanggal_update DESC NULLS LAST')->orderByDesc('id')->get();
  foreach($progress as $p) {
   $admission=$admissions->get($p->study_tracer_id);if(!$admission||(int)$p->siswa_id!==(int)$admission->siswa_id||isset($status[$admission->id]))continue;
   $award=$p->alumniProgressBeasiswa->first(fn($a)=>(int)$a->beasiswa_id===(int)$program->id||$this->key($a->beasiswa_snapshot['nama_beasiswa']??'')===$key);
   if($award)$status[$admission->id]=['accepted'=>$award->status_beasiswa==='diterima','evidence'=>'confirmed_award'];
   elseif($key==='kip'&&$p->penerima_kipk!==null)$status[$admission->id]=['accepted'=>(bool)$p->penerima_kipk,'evidence'=>'confirmed_award'];
  }
  $schoolMatches=[];
  $sources=SchoolScholarshipObservation::whereIn('study_tracer_id',$admissions->keys())->get();
  foreach($sources as $source) {
   $admission=$admissions->get($source->study_tracer_id);
   if(!$admission||(int)$source->siswa_id!==(int)$admission->siswa_id)continue;
   $name=SchoolScholarshipAnalytics::sourceProgram($source);
   if(!$name&&preg_match('/^BEBAS\s+IPI$/iu',trim($source->nilai_sumber)))$name='Bebas IPI';
   if ($name && $this->key($name) === $key) {
    $schoolMatches[$admission->id] = true;
    $status[$admission->id] ??= ['accepted'=>true,'evidence'=>'school_record'];
   }
  }
  // The TELADAN recipient list is reconciled against the school source.
  if ($key === 'beasiswa teladan') {
   $status = array_intersect_key($status, $schoolMatches);
  }
  $rows=$admissions->filter(fn($a)=>$status[$a->id]['accepted']??false)->unique('siswa_id')->map(fn($a)=>[
   'admissionId'=>$a->id,'name'=>$a->siswa->nama_lengkap,'university'=>$a->perguruanTinggi?->nama_pt,
   'program'=>$a->program_studi,'cohort'=>$a->siswa->tahun_lulus===null?null:(string)$a->siswa->tahun_lulus,'evidence'=>$status[$a->id]['evidence']
  ])->sortBy(fn($a)=>mb_strtolower($a['name']))->values();
  $perPage=12;$total=$rows->count();$lastPage=max(1,(int)ceil($total/$perPage));$page=max(1,min($page,$lastPage));
  return ['data'=>$rows->forPage($page,$perPage)->values()->all(),'total'=>$total,'perPage'=>$perPage,'currentPage'=>$page,'lastPage'=>$lastPage];
 }
}
