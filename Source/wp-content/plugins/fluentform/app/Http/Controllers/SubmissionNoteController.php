<?php

namespace FluentForm\App\Http\Controllers;

use Exception;
use FluentForm\App\Services\Submission\SubmissionService;

class SubmissionNoteController extends Controller
{
    public function get(SubmissionService $submissionService, $submissionId)
    {
        try {
            $attributes = $this->request->all();

            $sanitizeMap = [
                'page'     => 'intval',
                'per_page' => 'intval',
            ];
            $attributes = fluentform_backend_sanitizer($attributes, $sanitizeMap);

            return $this->sendSuccess(
                $submissionService->getNotes($submissionId, $attributes)
            );
        } catch (Exception $exception) {
            return $this->sendError([
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function store(SubmissionService $submissionService, $submissionId)
    {
        try {
            $attributes = $this->request->all();

            if (isset($attributes['note']['content'])) {
                $attributes['note']['content'] = wp_kses_post($attributes['note']['content']);
            }
            if (isset($attributes['note']['status'])) {
                $attributes['note']['status'] = sanitize_text_field($attributes['note']['status']);
            }

            return $this->sendSuccess(
                $submissionService->storeNote($submissionId, $attributes)
            );
        } catch (Exception $exception) {
            return $this->sendError([
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * Both ids come from the route: SubmissionPolicy authorizes the route's entry_id.
     */
    public function update(SubmissionService $submissionService, $submissionId, $noteId)
    {
        try {
            $attributes = $this->request->all();

            if (isset($attributes['note']['content'])) {
                $attributes['note']['content'] = wp_kses_post($attributes['note']['content']);
            }
            if (isset($attributes['note']['status'])) {
                $attributes['note']['status'] = sanitize_text_field($attributes['note']['status']);
            }

            return $this->sendSuccess(
                $submissionService->updateNote($submissionId, $noteId, $attributes)
            );
        } catch (Exception $exception) {
            return $this->sendError([
                'message' => $exception->getMessage(),
            ], $this->noteErrorStatus($exception));
        }
    }

    public function remove(SubmissionService $submissionService, $submissionId, $noteId)
    {
        try {
            return $this->sendSuccess(
                $submissionService->deleteNote($submissionId, $noteId)
            );
        } catch (Exception $exception) {
            return $this->sendError([
                'message' => $exception->getMessage(),
            ], $this->noteErrorStatus($exception));
        }
    }

    /**
     * 403 when the service refused another user's note, else the usual 422.
     *
     * @param Exception $exception
     * @return int
     */
    private function noteErrorStatus(Exception $exception)
    {
        return 403 === $exception->getCode() ? 403 : 422;
    }
}
