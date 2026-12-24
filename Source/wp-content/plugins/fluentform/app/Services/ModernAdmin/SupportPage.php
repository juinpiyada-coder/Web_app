<?php

namespace FluentForm\App\Services\ModernAdmin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

use FluentForm\App\Modules\AddOnModule;
use FluentForm\App\Modules\DocumentationModule;
use FluentForm\App\Modules\Acl\Acl;
use FluentForm\App\Modules\Registerer\TranslationString;

/**
 * Builds the Support (Docs) screen's localized payload.
 *
 * The legacy screen is a static PHP view — no ajax, no REST, no store — so
 * unlike every other modern module there is no request contract to preserve here.
 * What there IS is a small public extension surface that a Vue rewrite breaks
 * silently, and reproducing it faithfully is most of this class's job. Contract
 * map: openspec/changes/admin-ui-redesign-v2/support-contract-map.md
 *
 * Deliberately NOT built on Shell::vars(): that carries the currency config,
 * payment statuses, entry statuses and the ~250-entry country list that Entries
 * and Transactions share. None of it applies to a page of documentation links,
 * and the payload is inlined into the page HTML on every load.
 */
class SupportPage
{
    /**
     * Every outbound link the cards offer. Content rather than configuration,
     * which is why they are pinned here and asserted in a test — nothing fails
     * when one drifts.
     */
    const URLS = [
        'support'       => 'https://wpmanageninja.com/account/support-tickets/',
        // The docs moved to their own host; wpmanageninja.com/docs/fluent-form/
        // was where the legacy card pointed and is no longer the live home.
        'documentation' => 'https://docs.fluentforms.com/',
        // Separate site, separate audience — hooks, filters and the REST API.
        'developers'    => 'https://developers.fluentforms.com/',
        'community'     => 'https://community.wpmanageninja.com',
        // The legacy "Request a Feature" card's destination. The Figma design
        // has no card for it and the support card that absorbed its copy points
        // at the ticket queue instead — a different team and a different
        // triage path, so the link is kept even though the card is not.
        'feature'       => 'https://fluentforms.com/contact-us/',
        'review'        => 'https://wordpress.org/support/plugin/fluentform/reviews/#new-post',
    ];

    /** The tutorial the legacy "Get Started" card embeds. */
    const VIDEO_URL = 'https://www.youtube.com/embed/geJ9ZQGZz2o?si=PYY7lYWilINmngUV';

    /**
     * @return array
     */
    public static function payload()
    {
        return [
            'i18n'                => static::i18n(),
            'has_pro'             => defined('FLUENTFORMPRO'),
            // UI affordances only; the plugin routes re-verify server-side.
            'permissions'         => Acl::getCurrentUserPermissions(),
            // Same campaign slug the legacy card used, so the funnel keeps
            // attributing these clicks to the Support page.
            'upgrade_url'         => fluentform_upgrade_url('settings_support'),
            'guides'              => static::guides(),
            // Which of a dozen named plugins are installed is information a
            // user without a plugin capability could not otherwise obtain, and
            // this page sits a tier below the two places that previously
            // exposed it (Integrations, and an `install_plugins` ajax call).
            'plugins'             => static::canSeePlugins() ? static::plugins() : [],
            // Two booleans: the controller checks `install_plugins` on
            // installPlugin() (SuggestedPluginsController.php:44) and
            // `activate_plugins` on activatePlugin() (:109).
            'can_install_plugins'  => current_user_can('install_plugins'),
            'can_activate_plugins' => current_user_can('activate_plugins'),
            'support_urls'        => static::URLS,
            'video_url'           => static::VIDEO_URL,
        ];
    }

    /**
     * The generated bundle alone — no hand-maintained layer.
     *
     * `dev/bin/generate-modern-admin-i18n` emits an entry for every `$t()` literal in
     * admin-app/src, so this screen's strings are covered by construction. Entries
     * and Transactions merge a legacy PHP bundle on top only because a few of
     * those keys are deliberate rewordings of an older string; the Support
     * screen has no such predecessor, and adding an empty second bundle would
     * just be a place for the two to drift apart later.
     *
     * @return array
     */
    protected static function i18n()
    {
        return TranslationString::getModernAdminI18n();
    }

    /**
     * The user-guide links, filtered and then made safe to render.
     *
     * `fluentform/user_guide_links` is arbitrary third-party code: a row with
     * no `link` renders an anchor with no href, which reads as a styling bug
     * rather than a bad filter.
     *
     * Rows are appended to a FRESH array rather than unset from the filtered
     * one — unsetting leaves a hole in the keys, and a PHP array with holes
     * localizes as a JSON *object*, at which point `v-for` still iterates but
     * `.length` is undefined and the empty state never shows.
     *
     * @return array<int, array{title: string, link: string}>
     */
    protected static function guides()
    {
        // The same list the legacy view renders, through the same filters —
        // a second hard-coded copy is the parallel-implementation hazard.
        $guides = (new DocumentationModule())->getUserGuides();

        if (!is_array($guides)) {
            return [];
        }

        $clean = [];

        foreach ($guides as $guide) {
            if (!is_array($guide) || empty($guide['title']) || empty($guide['link'])) {
                continue;
            }

            // esc_url_raw drops javascript:/data: rather than escaping them,
            // returning '' — and the filter's author is not always the person
            // who installed the plugin.
            $link = esc_url_raw((string) $guide['link']);

            if (!$link) {
                continue;
            }

            $clean[] = [
                'title' => (string) $guide['title'],
                'link'  => $link,
            ];
        }

        return $clean;
    }

    /**
     * `activate_plugins` is what WordPress puts on the Plugins screen, so
     * anyone holding it can already enumerate this.
     *
     * @return bool
     */
    protected static function canSeePlugins()
    {
        return current_user_can('activate_plugins') || current_user_can('install_plugins');
    }

    /**
     * The suggested-plugin rows.
     *
     * Shaped from the same source as the Integrations grid, but NOT identically:
     * IntegrationsPage::plugins() also sets `type`, `group` and
     * `learn_more_url`, none of which this screen renders. The one visible
     * consequence is that Integrations offers a "Learn More" link to wporg and
     * the Support card does not — recorded rather than claimed away, because an
     * earlier version of this docblock asserted a parity that did not exist.
     *
     * `status` is NOT resolved here: AddOnModule::getSuggestedPlugins() already
     * sets it (AddOnModule.php:590-593) from file_exists() + is_plugin_active().
     *
     * @return array<int, array>
     */
    protected static function plugins()
    {
        $assetsUrl = fluentFormMix('img/suggested-plugins/');
        $rows = [];

        foreach ((new AddOnModule())->getSuggestedPlugins() as $key => $plugin) {
            $plugin['key'] = $key;
            $plugin['logo_url'] = $assetsUrl . (isset($plugin['logo']) ? $plugin['logo'] : '');
            $rows[] = $plugin;
        }

        return $rows;
    }
}
