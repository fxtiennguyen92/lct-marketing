<?php

namespace App\Http\Controllers;

use App\Integrations\Google\ServiceAccount;
use App\Integrations\Meta\MetaCredentials;

class GuideController extends Controller
{
    public function __invoke(ServiceAccount $serviceAccount, MetaCredentials $meta)
    {
        return view('guide', [
            'serviceAccountEmail' => $serviceAccount->email(),
            'hasSystemToken' => (bool) $meta->systemToken(),
        ]);
    }
}
