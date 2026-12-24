<?php

namespace FluentForm\App\Modules\Entries;

use FluentForm\App\Helpers\Helper;
use FluentForm\App\Services\ModernAdmin\EntriesPage;
use FluentForm\App\Services\ModernAdmin\Nav;
use FluentForm\App\Services\ModernAdmin\Vite;

class EntryViewRenderer
{
    public function renderEntries($form_id)
    {
        $form = wpFluent()->table('fluentform_forms')->find($form_id);

        Vite::enqueue('ff-modern-admin', 'src/main.js', array_merge([
            'rest'         => Helper::getRestInfo(),
            'initialRoute' => '/entries',
            'hasPro'       => defined('FLUENTFORMPRO'),
        ], Nav::payload(), EntriesPage::payload($form)));

        wpFluentForm('view')->render('admin.modern_form_entries', [
            'form_id' => $form_id,
        ]);
    }
}
