<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\Request;

class CompanySwitchController extends Controller
{
    public function index(Request $request)
    {
        $companies = $request->user()->accessibleCompanies()->withCount('dataSources')->get();

        if ($companies->count() === 1) {
            return $this->switch($request, $companies->first());
        }

        return view('companies.select', ['companies' => $companies]);
    }

    public function switch(Request $request, Company $company)
    {
        abort_unless($request->user()->canAccessCompany($company), 403);
        $request->user()->forceFill(['current_company_id' => $company->id])->save();

        return redirect()->route('dashboard');
    }
}
