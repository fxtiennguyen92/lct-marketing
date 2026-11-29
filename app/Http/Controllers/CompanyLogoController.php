<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Trả logo công ty qua PHP thay vì symlink public/storage,
 * để chạy được trên shared hosting (IONOS Web Hosting) không cho phép symlink trong thư mục web.
 */
class CompanyLogoController extends Controller
{
    public function __invoke(Request $request, Company $company)
    {
        $user = $request->user();
        abort_unless($user->isStaff() || $user->canAccessCompany($company), 404);

        $disk = Storage::disk('public');
        abort_unless($company->logo_path && $disk->exists($company->logo_path), 404);

        // URL có ?v=<thời điểm cập nhật> nên cache lâu được
        return $disk->response($company->logo_path, null, [
            'Cache-Control' => 'private, max-age=31536000, immutable',
        ]);
    }
}
