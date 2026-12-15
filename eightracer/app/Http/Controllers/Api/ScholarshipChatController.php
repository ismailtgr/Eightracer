<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use App\Services\Beasiswa\ScholarshipChat;
use Illuminate\Http\Request;

class ScholarshipChatController extends Controller
{
    private function input(Request $r): array
    {
        return $r->validate(['message' => 'required|string|min:3|max:2000', 'beasiswa_id' => 'nullable|integer|exists:basis_data_beasiswa,id', 'target_jenjang' => 'nullable|in:SMA,Kuliah', 'siswa_id' => 'prohibited', 'history' => 'prohibited']);
    }

    public function mine(Request $r, ScholarshipChat $service)
    {
        abort_unless($r->user()->role === 'siswa', 403);
        $input=$this->input($r);
        $personal = $service->requestsPersonalAssessment($input['message']);
        $profileMaintenance = $service->requestsProfileMaintenance($input['message']);
        if(!$personal && !$profileMaintenance && isset($input['beasiswa_id'])) {
            $program=\App\Models\BasisDataBeasiswa::where('is_active',true)->get()->sortByDesc(fn($p)=>mb_strlen($p->nama_beasiswa))->first(fn($p)=>mb_stripos($input['message'],$p->nama_beasiswa)!==false)
                ?? \App\Models\BasisDataBeasiswa::where('is_active',true)->findOrFail($input['beasiswa_id']);
            return response()->json(['data'=>$service->information($program,$input['message'],app(\App\Services\School\LocalStudentPreview::class)->enabled($r))]);
        }
        if ($profileMaintenance) unset($input['beasiswa_id']);
        $s = $r->user()->siswa;
        if (! $s) {
            abort_if($personal, 404, 'Akun belum terhubung dengan data siswa. Hubungi Admin Sekolah atau Guru BK untuk memeriksa akun.');
            return response()->json(['data' => $service->general($input)]);
        }
        return response()->json(['data' => $service->answer($s, $input)]);
    }

    public function staff(Request $r, Siswa $siswa, ScholarshipChat $service)
    {
        return response()->json(['data' => $service->answer($siswa, $this->input($r))]);
    }
}
