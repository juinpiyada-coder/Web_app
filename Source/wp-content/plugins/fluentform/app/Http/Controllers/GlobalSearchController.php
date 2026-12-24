<?php

namespace FluentForm\App\Http\Controllers;

use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Services\GlobalSearchService;

class GlobalSearchController extends Controller
{
    /**
     * Get the search links.
     *
     * @param  \FluentForm\App\Services\GlobalSearchService $globalSearchService
     * @return \WP_REST_Response
     */
    public function index(GlobalSearchService $globalSearchService)
    {
        if ('modern' !== $this->request->get('format')) {
            return $this->sendSuccess(
                $globalSearchService->get()
            );
        }

        $rawFormId = $this->request->get('form_id');

        if (null === $rawFormId || '' === $rawFormId) {
            return $this->sendSuccess($globalSearchService->getModernIndex());
        }

        // Read the id exactly as FormPolicy did: '12abc' normalizes to null there and skips the scope check.
        $formId = Acl::normalizeFormId($rawFormId);
        $rawEntryId = $this->request->get('entry_id');

        if ($formId && null !== $rawEntryId && '' !== $rawEntryId) {
            $entry = is_scalar($rawEntryId) && ctype_digit((string) $rawEntryId)
                ? $globalSearchService->getModernFormEntry($formId, (int) $rawEntryId)
                : null;

            if (!$entry) {
                return $this->sendError([
                    'message' => __('Entry not found.', 'fluentform'),
                ], 404);
            }

            return $this->sendSuccess(['entry' => $entry]);
        }

        $form = $formId ? $globalSearchService->getModernFormScreens($formId) : null;

        if (!$form) {
            return $this->sendError([
                'message' => __('Form not found.', 'fluentform'),
            ], 404);
        }

        return $this->sendSuccess(['form' => $form]);
    }
}
