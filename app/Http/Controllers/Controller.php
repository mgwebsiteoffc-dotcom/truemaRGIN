<?php

namespace App\Http\Controllers;

use App\Support\TrueMargin;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * The workspace that owns this request. Admins have no workspace, so
     * brand endpoints answer with a clean 403 instead of a server error.
     */
    protected function requireWorkspace(Request $request): string
    {
        $wid = TrueMargin::currentWorkspace($request->attributes->get('uid'));

        if (!$wid) {
            throw new HttpResponseException(
                response()->json(['error' => 'No brand account is linked to this login'], 403)
            );
        }

        return $wid;
    }
}
