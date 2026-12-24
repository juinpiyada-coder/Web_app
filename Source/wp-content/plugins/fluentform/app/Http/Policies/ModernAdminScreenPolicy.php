<?php

namespace FluentForm\App\Http\Policies;

use FluentForm\App\Services\ModernAdmin\Screens;
use FluentForm\Framework\Foundation\Policy;
use FluentForm\Framework\Http\Request\Request;

class ModernAdminScreenPolicy extends Policy
{
    public function verifyRequest(Request $request)
    {
        // The URL's screen, not `$request->get()`: a query `?screen=` would otherwise authorize a different screen than the one served.
        return Screens::canView(sanitize_key($request->route('screen')), (int) $request->get('form_id'));
    }
}
