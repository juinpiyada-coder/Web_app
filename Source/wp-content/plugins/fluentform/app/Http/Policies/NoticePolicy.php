<?php

namespace FluentForm\App\Http\Policies;

use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Services\ModernAdmin\OwnedNotices;
use FluentForm\Framework\Http\Request\Request;

class NoticePolicy extends FormPolicy
{
    public function noticeActions(Request $request)
    {
        $noticeName = sanitize_text_field($request->get('notice_name'));

        if (!OwnedNotices::isOwned($noticeName)) {
            return parent::verifyRequest($request);
        }

        return Acl::hasPermission(OwnedNotices::capability($noticeName));
    }

    public function ownedNotices()
    {
        return Acl::hasPermission('fluentform_dashboard_access');
    }
}
