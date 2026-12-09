<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BasisDataBeasiswa;
use App\Services\Auth\SchoolAccess;
use App\Services\Beasiswa\StudentScholarshipCatalog;
use Illuminate\Http\Request;

class AdminScholarshipCatalogController extends Controller
{
    public function index(Request $request, StudentScholarshipCatalog $catalog)
    {
        abort_unless(SchoolAccess::isStaff($request->user()), 403);
        abort_if(array_diff(array_keys($request->all()), ['page']), 422);
        $request->validate(['page' => 'nullable|integer|min:1|max:1000']);

        $page = BasisDataBeasiswa::where('is_active', true)
            ->orderByRaw('LOWER(nama_beasiswa)')->orderBy('id')->paginate(12);
        $page->getCollection()->transform(fn ($program) => $catalog->program($program));

        return response()->json($page);
    }
}
