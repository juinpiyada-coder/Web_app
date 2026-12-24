<?php

namespace FluentForm\App\Modules;

class DocumentationModule
{
    /**
     * The user-guide list, after both the current and deprecated filters.
     *
     * Public because the modern Support presenter renders the same list
     * (app/Services/ModernAdmin/SupportPage.php). Widened rather than copied: a second
     * hard-coded copy of these eleven links would drift, and only one of the
     * two copies would see a site's `fluentform/user_guide_links` subscriber.
     *
     * @return array<int, array{title: string, link: string}>
     */
    public function getUserGuides()
    {
        $guides = [
            [
                'title' => __('Getting started with Fluent Forms', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/getting-started',
            ],
            [
                'title' => __('Setting up form submission confirmation', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/setup-form-submission-confirmation-message',
            ],
            [
                'title' => __('Form layout settings', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/form-layout-settings',
            ],
            [
                'title' => __('Conditional logics', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/set-up-forms-with-conditional-logic',
            ],
            [
                'title' => __('Managing form submissions', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/managing-entries',
            ],
            [
                'title' => __('Setting up email notifications', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/setup-adminuser-email-notifications',
            ],
            [
                'title' => __('Mailchimp integration', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/integrate-mailchimp',
            ],
            [
                'title' => __('Slack integration', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/integrate-slack',
            ],
            [
                'title' => __('Form restrictions', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/form-restrictions-feature',
            ],
            [
                'title' => __('Setup conditional confirmation messages', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/conditional-confirmation-message',
            ],
            [
                'title' => __('Predefined form fields', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/form-fields-overview',
            ],
            // Twelfth, and the count matters: the modern Support screen lays these
            // out in two columns, so an odd list leaves a widow in the last
            // row. Payments was also the largest capability with no guide here.
            [
                'title' => __('Create a payment form', 'fluentform'),
                'link'  => 'https://docs.fluentforms.com/create-a-payment-form',
            ],
        ];
    
        $guides = apply_filters_deprecated(
            'fluentform_user_guide_links',
            [
                $guides
            ],
            FLUENTFORM_FRAMEWORK_UPGRADE,
            'fluentform/user_guide_links',
            'Use fluentform/user_guide_links instead of fluentform_user_guide_links'
        );

        return apply_filters('fluentform/user_guide_links', $guides);
    }
}
