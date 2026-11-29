<?php

namespace App\Http\Controllers;

use App\Models\Annotation;
use App\Models\Company;
use Illuminate\Http\Request;

class AnnotationController extends Controller
{
    public function index(Company $company)
    {
        return response()->json($company->annotations()->orderByDesc('date')->limit(200)->get(['id', 'date', 'label']));
    }

    public function store(Request $request, Company $company)
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'label' => ['required', 'string', 'max:120'],
        ]);

        $annotation = $company->annotations()->create($data + ['created_by' => $request->user()->id]);

        return response()->json($annotation->only(['id', 'date', 'label']), 201);
    }

    public function destroy(Company $company, Annotation $annotation)
    {
        abort_unless($annotation->company_id === $company->id, 404);
        $annotation->delete();

        return response()->noContent();
    }
}
