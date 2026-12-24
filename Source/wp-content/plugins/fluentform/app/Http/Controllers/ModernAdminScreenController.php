<?php

namespace FluentForm\App\Http\Controllers;

use FluentForm\App\Services\ModernAdmin\ScreenI18n;
use FluentForm\App\Services\ModernAdmin\Screens;

class ModernAdminScreenController extends Controller
{
    public function show($screen)
    {
        $screen = sanitize_key($screen);
        $formId = (int) $this->request->get('form_id');
        // Asked by global search, which lists screens and needs none of their live status.
        $options = ['light' => (bool) $this->request->get('light')];

        // A form deleted in another tab: answer "not found" rather than hand the presenter a null form.
        if (Screens::needsForm($screen) && !Screens::formExists($formId)) {
            return $this->sendError(['message' => __('This form no longer exists.', 'fluentform')], 404);
        }

        $clientI18nHash = $this->request->get('i18n_base');

        if (null === $clientI18nHash) {
            return $this->sendSuccess(Screens::payload($screen, $formId, $options));
        }

        $buildPayload = function () use ($screen, $formId, $options) {
            return Screens::payload($screen, $formId, $options);
        };

        return $this->sendSuccess(ScreenI18n::payload($buildPayload, sanitize_text_field($clientI18nHash)));
    }
}
