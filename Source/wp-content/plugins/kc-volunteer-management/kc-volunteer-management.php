<?php
/**
 * Plugin Name: Karam Chand Volunteer Management
 * Description: Volunteer registration, team management, activity submissions and administration for the Karam Chand website.
 * Version: 1.5.9-alpha.53
 * Author: Karam Chand Website Team
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: kc-volunteer-management
 */

if (!defined('ABSPATH')) { exit; }

final class KC_Volunteer_Management {
    const VERSION = '1.5.9-alpha.53';
    const CAP_ADMIN = 'kc_manage_volunteers';

    public function __construct() {
        register_activation_hook(__FILE__, [$this, 'activate']);
        add_action('init', [$this, 'maybe_upgrade'], 1);
        add_action('init', [$this, 'register_shortcodes']);
        add_action('admin_menu', [$this, 'admin_menu']);
        add_action('admin_post_nopriv_kc_register_volunteer', [$this, 'handle_registration']);
        add_action('admin_post_kc_register_volunteer', [$this, 'handle_registration']);
        add_action('admin_post_kc_add_member', [$this, 'handle_add_member']);
        add_action('admin_post_kc_review_member', [$this, 'handle_review_member']);
        add_action('admin_post_kc_admin_reassign_member', [$this, 'handle_admin_reassign_member']);
        add_action('admin_post_kc_save_plugin_settings', [$this, 'handle_save_plugin_settings']);
        add_action('admin_post_kc_submit_activity', [$this, 'handle_submit_activity']);
        add_action('admin_post_kc_review_activity', [$this, 'handle_review_activity']);
        add_action('admin_post_kc_review_inquiry', [$this, 'handle_review_inquiry']);
        add_action('admin_post_kc_update_registration', [$this, 'handle_update_registration']);
        add_action('admin_post_kc_update_volunteer_profile', [$this, 'handle_update_volunteer_profile']);
        add_action('admin_post_kc_update_team_member_profile', [$this, 'handle_update_team_member_profile']);
        add_action('admin_post_nopriv_kc_portal_login', [$this, 'handle_portal_login']);
        add_action('admin_post_kc_portal_login', [$this, 'handle_portal_login']);
        add_action('admin_post_nopriv_kc_frontend_lostpassword', [$this, 'handle_frontend_lostpassword']);
        add_action('admin_post_kc_frontend_lostpassword', [$this, 'handle_frontend_lostpassword']);
        add_action('admin_post_kc_send_thread_message', [$this, 'handle_thread_message']);
        add_action('admin_post_kc_activity_like', [$this, 'handle_activity_like']);
        add_action('admin_post_kc_activity_comment', [$this, 'handle_activity_comment']);
        add_action('admin_post_kc_activity_repost', [$this, 'handle_activity_repost']);
        add_action('admin_post_kc_export_activity_report', [$this, 'handle_export_activity_report']);
        add_action('admin_post_kc_merge_sharkaghat_locations', [$this, 'handle_merge_sharkaghat_locations']);
        add_action('admin_post_kc_save_location', [$this, 'handle_save_location']);
        add_action('admin_post_kc_delete_location', [$this, 'handle_delete_location']);
        add_action('admin_post_kc_merge_location_duplicate', [$this, 'handle_merge_location_duplicate']);
        add_action('admin_post_kc_send_inquiry', [$this, 'handle_inquiry_submission']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('template_redirect', [$this, 'disable_portal_page_cache'], 0);
        add_filter('login_redirect', [$this, 'filter_login_redirect'], 99, 3);
        add_filter('show_admin_bar', [$this, 'filter_admin_bar'], 99);
        add_action('admin_init', [$this, 'restrict_volunteer_admin_access']);
        add_filter('wp_authenticate_user', [$this, 'block_pending_volunteer_login'], 20, 2);
        add_filter('wp_authenticate_user', [$this, 'block_pending_team_member_login'], 21, 2);
        // Fluent Forms Form ID 3 integration: create pending volunteer accounts after submission.
        add_action('fluentform/submission_inserted', [$this, 'handle_fluentform_registration'], 20, 3);
        add_action('fluentform/submission_inserted', [$this, 'handle_fluentform_member_registration'], 21, 3);
        add_filter('fluentform/filter_insert_data', [$this, 'remove_fluentform_password_from_entry'], 20, 1);
    }

    public function filter_login_redirect($redirect_to, $requested_redirect_to, $user) {
        if (!($user instanceof WP_User)) return $redirect_to;

        // Keep WordPress core admin-login flow intact. A login initiated from
        // /wp-admin/ must return to the backend, not be forced to the portal.
        // The front-end portal login has its own explicit role-based redirect
        // in handle_portal_login(), so administrators using that form still
        // land on /admin-dashboard/.
        if (user_can($user, self::CAP_ADMIN) || in_array('administrator', (array) $user->roles, true)) {
            if (empty($requested_redirect_to)) return admin_url();
            return $redirect_to;
        }

        if (in_array('kc_volunteer', (array) $user->roles, true)) return home_url('/volunteer-dashboard/');
        if (in_array('kc_pending_volunteer', (array) $user->roles, true)) return home_url('/volunteer-registration/');
        if (in_array('kc_team_member', (array) $user->roles, true)) return home_url('/member-dashboard/');
        return $redirect_to;
    }

    public function filter_admin_bar($show) {
        if (!is_user_logged_in()) return $show;
        $user = wp_get_current_user();
        if (current_user_can(self::CAP_ADMIN) || in_array('kc_volunteer', (array) $user->roles, true) || in_array('kc_pending_volunteer', (array) $user->roles, true) || in_array('kc_team_member', (array) $user->roles, true) || in_array('kc_pending_team_member', (array) $user->roles, true)) return false;
        return $show;
    }

    public function restrict_volunteer_admin_access() {
        if (!is_user_logged_in() || !is_admin() || wp_doing_ajax()) return;
        if (defined('DOING_CRON') && DOING_CRON) return;

        // admin-post.php is WordPress' front-end form-processing endpoint.
        // WordPress reports is_admin() as true for this endpoint, but it must
        // remain accessible to logged-in Volunteers and Team Members so their
        // Inquiry, Activity and Profile forms can reach their registered
        // admin_post_{action} handlers instead of being redirected to a portal.
        $request_script = isset($_SERVER['PHP_SELF']) ? basename(wp_unslash($_SERVER['PHP_SELF'])) : '';
        $request_path = isset($_SERVER['REQUEST_URI']) ? (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI']), PHP_URL_PATH) : '';
        if ($request_script === 'admin-post.php' || preg_match('~/(?:wp-admin/)?admin-post\\.php$~i', $request_path)) return;
        if (current_user_can(self::CAP_ADMIN) || current_user_can('manage_options')) return;
        $user = wp_get_current_user();
        if (in_array('kc_volunteer', (array) $user->roles, true)) { wp_safe_redirect(home_url('/volunteer-dashboard/')); exit; }
        if (in_array('kc_pending_volunteer', (array) $user->roles, true)) { wp_safe_redirect(home_url('/volunteer-registration/')); exit; }
        if (in_array('kc_team_member', (array) $user->roles, true)) { wp_safe_redirect(home_url('/member-dashboard/')); exit; }
        if (in_array('kc_pending_team_member', (array) $user->roles, true)) { wp_safe_redirect(home_url('/member-login/?status=pending')); exit; }
    }

    public function block_pending_volunteer_login($user, $password) {
        if (is_wp_error($user) || !($user instanceof WP_User)) return $user;
        if (in_array('kc_pending_volunteer', (array) $user->roles, true)) {
            return new WP_Error('kc_volunteer_pending_approval', __('Your volunteer registration is awaiting administrator approval. Please try again after approval.', 'kc-volunteer-management'));
        }
        return $user;
    }

    public function block_pending_team_member_login($user, $password) {
        if (is_wp_error($user) || !($user instanceof WP_User)) return $user;
        if (in_array('kc_pending_team_member', (array) $user->roles, true)) {
            return new WP_Error('kc_team_member_pending_approval', __('Your team member registration is awaiting approval from your Volunteer or Admin.', 'kc-volunteer-management'));
        }
        return $user;
    }

    private function table($name) {
        global $wpdb;
        return $wpdb->prefix . 'kc_' . $name;
    }

    public function maybe_upgrade() {
        if (get_option('kc_vm_db_version') !== self::VERSION) $this->activate();
    }

    public function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $sql = [];

        $sql[] = "CREATE TABLE {$this->table('volunteer_profiles')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            volunteer_code varchar(40) NOT NULL,
            phone varchar(30) NOT NULL DEFAULT '',
            district_id bigint(20) unsigned NULL,
            tehsil_id bigint(20) unsigned NULL,
            panchayat_id bigint(20) unsigned NULL,
            village_id bigint(20) unsigned NULL,
            location_id bigint(20) unsigned NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY user_id (user_id),
            UNIQUE KEY volunteer_code (volunteer_code),
            KEY status (status),
            KEY tehsil_id (tehsil_id),
            KEY panchayat_id (panchayat_id),
            KEY village_id (village_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('teams')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            volunteer_user_id bigint(20) unsigned NOT NULL,
            team_name varchar(190) NOT NULL,
            team_code varchar(40) NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'active',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY volunteer_user_id (volunteer_user_id),
            UNIQUE KEY team_code (team_code)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('team_members')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            team_id bigint(20) unsigned NOT NULL,
            full_name varchar(190) NOT NULL,
            phone varchar(30) NOT NULL DEFAULT '',
            email varchar(190) NOT NULL DEFAULT '',
            user_id bigint(20) unsigned NULL,
            father_name varchar(190) NOT NULL DEFAULT '',
            gender varchar(30) NOT NULL DEFAULT '',
            profile_image text NULL,
            voting_members int(10) unsigned NOT NULL DEFAULT 0,
            family_members longtext NULL,
            reviewed_by bigint(20) unsigned NULL,
            reviewed_at datetime NULL,
            tehsil_id bigint(20) unsigned NULL,
            panchayat_id bigint(20) unsigned NULL,
            village_id bigint(20) unsigned NULL,
            location_id bigint(20) unsigned NULL,
            status varchar(20) NOT NULL DEFAULT 'active',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY team_id (team_id),
            KEY user_id (user_id),
            KEY location_id (location_id),
            KEY tehsil_id (tehsil_id),
            KEY panchayat_id (panchayat_id),
            KEY village_id (village_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('locations')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            parent_id bigint(20) unsigned NULL,
            location_type varchar(30) NOT NULL,
            name varchar(190) NOT NULL,
            code varchar(60) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'active',
            PRIMARY KEY  (id),
            KEY parent_id (parent_id),
            KEY location_type (location_type)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('activities')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            volunteer_user_id bigint(20) unsigned NOT NULL,
            submitted_by_user_id bigint(20) unsigned NULL,
            team_member_id bigint(20) unsigned NULL,
            title varchar(190) NOT NULL,
            category varchar(100) NOT NULL DEFAULT '',
            description longtext NOT NULL,
            activity_date date NOT NULL,
            location_id bigint(20) unsigned NULL,
            people_reached int(10) unsigned NOT NULL DEFAULT 0,
            status varchar(30) NOT NULL DEFAULT 'pending',
            visibility varchar(20) NOT NULL DEFAULT 'team',
            admin_comment text NULL,
            reviewed_by bigint(20) unsigned NULL,
            reviewed_at datetime NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY volunteer_user_id (volunteer_user_id),
            KEY submitted_by_user_id (submitted_by_user_id),
            KEY team_member_id (team_member_id),
            KEY status (status),
            KEY activity_date (activity_date),
            KEY location_id (location_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('activity_members')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            activity_id bigint(20) unsigned NOT NULL,
            member_id bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY activity_member (activity_id,member_id),
            KEY member_id (member_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('activity_likes')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            activity_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY activity_user (activity_id,user_id),
            KEY user_id (user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('activity_comments')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            activity_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            parent_id bigint(20) unsigned NULL,
            comment longtext NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY activity_id (activity_id),
            KEY parent_id (parent_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('activity_reposts')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            activity_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY activity_user (activity_id,user_id),
            KEY user_id (user_id),
            KEY created_at (created_at)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('activity_media')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            activity_id bigint(20) unsigned NOT NULL,
            attachment_id bigint(20) unsigned NOT NULL,
            media_type varchar(20) NOT NULL DEFAULT 'image',
            PRIMARY KEY  (id),
            KEY activity_id (activity_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('registration_requests')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            requested_name varchar(190) NOT NULL,
            requested_phone varchar(30) NOT NULL DEFAULT '',
            status varchar(20) NOT NULL DEFAULT 'pending',
            admin_note text NULL,
            created_at datetime NOT NULL,
            reviewed_at datetime NULL,
            PRIMARY KEY  (id),
            KEY status (status),
            UNIQUE KEY user_id (user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('inquiries')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            team_member_id bigint(20) unsigned NOT NULL,
            member_user_id bigint(20) unsigned NOT NULL,
            volunteer_user_id bigint(20) unsigned NOT NULL,
            subject varchar(190) NOT NULL DEFAULT '',
            message longtext NOT NULL,
            status varchar(30) NOT NULL DEFAULT 'pending',
            review_comment text NULL,
            reviewed_by bigint(20) unsigned NULL,
            reviewed_at datetime NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY member_user_id (member_user_id),
            KEY volunteer_user_id (volunteer_user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('messages')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            context_type varchar(20) NOT NULL,
            context_id bigint(20) unsigned NOT NULL,
            sender_user_id bigint(20) unsigned NOT NULL,
            message longtext NOT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY context_lookup (context_type,context_id),
            KEY sender_user_id (sender_user_id)
        ) $charset;";

        $sql[] = "CREATE TABLE {$this->table('audit_logs')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            actor_user_id bigint(20) unsigned NOT NULL,
            action varchar(100) NOT NULL,
            object_type varchar(50) NOT NULL DEFAULT '',
            object_id bigint(20) unsigned NULL,
            details text NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY actor_user_id (actor_user_id),
            KEY action (action),
            KEY created_at (created_at)
        ) $charset;";

        foreach ($sql as $statement) { dbDelta($statement); }

        // Consolidate historical duplicate hierarchy rows before legacy profile backfill.
        $this->deduplicate_location_records();

        // Backfill location IDs for older profiles using previously saved Fluent Forms metadata.
        $legacy_volunteers=$wpdb->get_results("SELECT user_id FROM {$this->table('volunteer_profiles')} WHERE tehsil_id IS NULL OR panchayat_id IS NULL OR village_id IS NULL");
        foreach((array)$legacy_volunteers as $legacy){
            $parts=get_user_meta((int)$legacy->user_id,'kc_location_hierarchy',true);
            if(!is_array($parts)||!$parts)$parts=[get_user_meta((int)$legacy->user_id,'kc_assembly_constituency',true),get_user_meta((int)$legacy->user_id,'kc_tehsil',true),get_user_meta((int)$legacy->user_id,'kc_panchayat',true),get_user_meta((int)$legacy->user_id,'kc_village',true)];
            $ids=$this->save_location_hierarchy($parts);
            if($ids['location_id'])$wpdb->update($this->table('volunteer_profiles'),['tehsil_id'=>$ids['tehsil_id'],'panchayat_id'=>$ids['panchayat_id'],'village_id'=>$ids['village_id'],'location_id'=>$ids['location_id']],['user_id'=>(int)$legacy->user_id]);
        }
        $legacy_members=$wpdb->get_results("SELECT id,user_id FROM {$this->table('team_members')} WHERE tehsil_id IS NULL OR panchayat_id IS NULL OR village_id IS NULL");
        foreach((array)$legacy_members as $legacy){
            $parts=get_user_meta((int)$legacy->user_id,'kc_location_hierarchy',true);
            if(!is_array($parts)||!$parts)$parts=[get_user_meta((int)$legacy->user_id,'kc_assembly_constituency',true),get_user_meta((int)$legacy->user_id,'kc_tehsil',true),get_user_meta((int)$legacy->user_id,'kc_panchayat',true),get_user_meta((int)$legacy->user_id,'kc_village',true)];
            $ids=$this->save_location_hierarchy($parts);
            if($ids['location_id'])$wpdb->update($this->table('team_members'),['tehsil_id'=>$ids['tehsil_id'],'panchayat_id'=>$ids['panchayat_id'],'village_id'=>$ids['village_id'],'location_id'=>$ids['location_id']],['id'=>(int)$legacy->id]);
        }

        add_role('kc_volunteer', 'Volunteer', ['read' => true]);
        add_role('kc_pending_volunteer', 'Pending Volunteer', ['read' => true]);
        add_role('kc_team_member', 'Team Member', ['read' => true]);
        add_role('kc_pending_team_member', 'Pending Team Member', ['read' => true]);

        $admin = get_role('administrator');
        if ($admin) { $admin->add_cap(self::CAP_ADMIN); }

        update_option('kc_vm_db_version', self::VERSION);
    }

    public function enqueue_assets() {
        wp_register_style('kc-vm-style', plugin_dir_url(__FILE__) . 'assets/kc-vm.css', [], self::VERSION);
        wp_enqueue_style('kc-vm-style');
        $ui = $this->get_plugin_ui_settings();
        $custom_css = ':root{--kc-ui-font:' . esc_attr($ui['font_family']) . ';--kc-ui-heading:' . esc_attr($ui['heading_color']) . ';--kc-ui-text:' . esc_attr($ui['text_color']) . ';--kc-ui-primary:' . esc_attr($ui['primary_color']) . ';--kc-ui-button:' . esc_attr($ui['button_color']) . ';--kc-ui-button-text:' . esc_attr($ui['button_text_color']) . ';}' .
            '.kc-vd-shell,.kc-vd-shell *{font-family:var(--kc-ui-font),sans-serif!important}.kc-vd-main h1,.kc-vd-main h2{font-size:' . absint($ui['heading_size']) . 'px!important;color:var(--kc-ui-heading)!important}.kc-vd-main h3,.kc-vd-main h4{font-size:' . absint($ui['subheading_size']) . 'px!important}.kc-vd-main p,.kc-vd-main td,.kc-vd-main th,.kc-vd-main label{font-size:' . absint($ui['text_size']) . 'px!important;color:var(--kc-ui-text)}.kc-vd-main .kc-button,.kc-vd-main button,.kc-vd-main input[type=submit]{font-size:' . absint($ui['button_size']) . 'px!important;background:var(--kc-ui-button)!important;border-color:var(--kc-ui-button)!important;color:var(--kc-ui-button-text)!important}';
        wp_add_inline_style('kc-vm-style', $custom_css);
        $font_map = ['Fredoka'=>'Fredoka:wght@400;500','Roboto'=>'Roboto:wght@400;500;600','Open Sans'=>'Open+Sans:wght@400;500;600','Lato'=>'Lato:wght@400;700','Montserrat'=>'Montserrat:wght@400;500;600','Poppins'=>'Poppins:wght@400;500;600','Inter'=>'Inter:wght@400;500;600'];
        $font_key = $this->get_plugin_ui_settings()['font_family'];
        $font_query = $font_map[$font_key] ?? '';
        if ($font_query) wp_enqueue_style('kc-vm-selected-font', 'https://fonts.googleapis.com/css2?family=' . $font_query . '&display=swap', [], null);
        wp_register_script('kc-vm-dashboard', '', [], self::VERSION, true);
        wp_enqueue_script('kc-vm-dashboard');
        wp_add_inline_script('kc-vm-dashboard', "document.addEventListener('click',function(e){var b=e.target.closest('[data-copy-url]');if(!b)return;var url=b.getAttribute('data-copy-url');if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(url).then(function(){var old=b.textContent;b.textContent='Copied!';setTimeout(function(){b.textContent=old;},1800);});}else{var i=document.createElement('textarea');i.value=url;document.body.appendChild(i);i.select();try{document.execCommand('copy');b.textContent='Copied!';}catch(err){}document.body.removeChild(i);}});");
    }


    /** Normalize mobile input to a digits-only login identifier. */
    private function normalize_mobile($phone) {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        return $digits ?: '';
    }

    /** Prevent cached dashboard HTML from showing stale counts or approval states. */
    public function disable_portal_page_cache() {
        if (!is_user_logged_in() || is_admin()) return;
        $path = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        if (!preg_match('~/(?:admin-dashboard|volunteer-dashboard|member-dashboard|my-team|my-activities|reporting)(?:/|\?|$)~i', $path)) return;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        if (!headers_sent()) nocache_headers();
    }


    /** Merge duplicate location rows while preserving every linked record and child. */
    private function deduplicate_location_records() {
        global $wpdb;
        $table=$this->table('locations');
        // Repeat so duplicate children become adjacent after duplicate parents are merged.
        for($pass=0;$pass<8;$pass++){
            $groups=$wpdb->get_results("SELECT COALESCE(parent_id,0) parent_key,location_type,LOWER(TRIM(name)) name_key,COUNT(*) total FROM {$table} GROUP BY COALESCE(parent_id,0),location_type,LOWER(TRIM(name)) HAVING COUNT(*)>1");
            if(!$groups) break;
            $changed=false;
            foreach($groups as $group){
                if((int)$group->parent_key>0){
                    $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$table} WHERE COALESCE(parent_id,0)=%d AND location_type=%s AND LOWER(TRIM(name))=%s ORDER BY id ASC",(int)$group->parent_key,$group->location_type,$group->name_key));
                } else {
                    $ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM {$table} WHERE (parent_id IS NULL OR parent_id=0) AND location_type=%s AND LOWER(TRIM(name))=%s ORDER BY id ASC",$group->location_type,$group->name_key));
                }
                $ids=array_values(array_unique(array_map('intval',(array)$ids)));
                if(count($ids)<2) continue;
                $keep=array_shift($ids);
                $wpdb->query('START TRANSACTION');$ok=true;
                foreach($ids as $duplicate){
                    if($wpdb->update($table,['parent_id'=>$keep],['parent_id'=>$duplicate])===false)$ok=false;
                    $map=['volunteer_profiles'=>['district_id','tehsil_id','panchayat_id','village_id','location_id'],'team_members'=>['tehsil_id','panchayat_id','village_id','location_id'],'activities'=>['location_id']];
                    foreach($map as $suffix=>$columns)foreach($columns as $column)if($wpdb->update($this->table($suffix),[$column=>$keep],[$column=>$duplicate])===false)$ok=false;
                    if($wpdb->delete($table,['id'=>$duplicate])===false)$ok=false;
                }
                if($ok){$wpdb->query('COMMIT');$changed=true;}else{$wpdb->query('ROLLBACK');error_log('KC Volunteer Management: duplicate location consolidation failed: '.$wpdb->last_error);}
            }
            if(!$changed) break;
        }
    }

    /** Recursively flatten Fluent Forms values, including JSON-encoded chained selects. */
    /** Resolve/create Assembly > Tehsil > Panchayat > Village IDs. */
    private function save_location_hierarchy($parts) {
        global $wpdb;
        $parts=array_values(array_filter(array_map('sanitize_text_field',(array)$parts),static function($v){return $v!=='';}));
        $parts=array_slice($parts,0,4); $types=['assembly','tehsil','panchayat','village'];
        $table=$this->table('locations'); $parent=0; $ids=['assembly_id'=>0,'tehsil_id'=>0,'panchayat_id'=>0,'village_id'=>0];
        foreach($parts as $i=>$name){
            $type=$types[$i]??'village';
            // Serialize creation for this exact hierarchy node. Concurrent registrations
            // otherwise can both SELECT no row and INSERT duplicate locations.
            $lock_key='kc_loc_'.md5(strtolower(trim($name)).'|'.$type.'|'.$parent);
            $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 5)',$lock_key));
            if($parent) $id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE LOWER(TRIM(name))=LOWER(TRIM(%s)) AND location_type=%s AND parent_id=%d ORDER BY id ASC LIMIT 1",$name,$type,$parent));
            else $id=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE LOWER(TRIM(name))=LOWER(TRIM(%s)) AND location_type=%s AND (parent_id IS NULL OR parent_id=0) ORDER BY id ASC LIMIT 1",$name,$type));
            if(!$id && $wpdb->insert($table,['parent_id'=>$parent?:null,'location_type'=>$type,'name'=>$name,'code'=>'','status'=>'active'])) $id=(int)$wpdb->insert_id;
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',$lock_key));
            if(!$id) continue;
            $key=['assembly_id','tehsil_id','panchayat_id','village_id'][$i]??'village_id'; $ids[$key]=$id; $parent=$id;
        }
        $ids['location_id']=$ids['village_id']?:($ids['panchayat_id']?:($ids['tehsil_id']?:$ids['assembly_id']));
        return $ids;
    }

    private function whatsapp_url($phone) {
        $digits=preg_replace('/\D+/','',(string)$phone); if(strlen($digits)===10)$digits='91'.$digits;
        return strlen($digits)>=10?'https://wa.me/'.rawurlencode($digits):'';
    }

    private function flatten_form_values($value) {
        if (is_object($value)) $value = (array) $value;
        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') return [];
            $decoded = json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) return $this->flatten_form_values($decoded);
            $parts = preg_split('/\s*(?:\||>|,)\s*/u', $trimmed);
            $parts = is_array($parts) ? $parts : [$trimmed];
            return array_values(array_filter(array_map('sanitize_text_field', $parts), static function($part) { return $part !== ''; }));
        }
        if (is_array($value)) {
            $values = [];
            foreach ($value as $part) $values = array_merge($values, $this->flatten_form_values($part));
            return $values;
        }
        if (is_scalar($value)) {
            $part = sanitize_text_field((string) $value);
            return $part === '' ? [] : [$part];
        }
        return [];
    }

    /** Fluent Forms checkbox values vary by version; accept any explicit non-false value. */
    private function consent_is_accepted($value) {
        $values = $this->flatten_form_values($value);
        if (!$values) return false;
        foreach ($values as $item) {
            if (!in_array(strtolower(trim((string) $item)), ['', '0', 'false', 'no', 'off', 'unchecked'], true)) return true;
        }
        return false;
    }

    private function mobile_values_match($left, $right) {
        $a = $this->normalize_mobile($left);
        $b = $this->normalize_mobile($right);
        if ($a === '' || $b === '') return false;
        return $a === $b || (strlen($a) >= 10 && strlen($b) >= 10 && substr($a, -10) === substr($b, -10));
    }

    /** Resolve mobile/email/legacy username to a WordPress login without changing existing accounts. */
    private function resolve_login_identifier($identifier) {
        global $wpdb;
        $identifier = trim((string) $identifier);
        if ($identifier === '') return '';

        // Preserve legacy email-based accounts and normal WordPress usernames.
        if (is_email($identifier)) {
            $by_email = get_user_by('email', sanitize_email($identifier));
            return $by_email ? $by_email->user_login : $identifier;
        }
        $by_login = get_user_by('login', $identifier);
        if ($by_login) return $by_login->user_login;

        // New accounts use digits-only mobile usernames. Also support older accounts
        // whose mobile number was saved in user meta while their username stayed unchanged.
        $mobile = $this->normalize_mobile($identifier);
        if (!$mobile || strlen($mobile) < 10 || strlen($mobile) > 15) return $identifier;
        $by_mobile_login = get_user_by('login', $mobile);
        if ($by_mobile_login) return $by_mobile_login->user_login;

        // Also match common Indian country-code formatting (91/+91) by last ten digits.
        $mobile_tail = strlen($mobile) >= 10 ? substr($mobile, -10) : $mobile;
        $by_tail_login = get_user_by('login', $mobile_tail);
        if ($by_tail_login) return $by_tail_login->user_login;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ('kc_mobile_number','billing_phone','phone') AND meta_value <> '' LIMIT 5000"
        ));
        if ($rows) {
            foreach ($rows as $row) {
                $stored_mobile = $this->normalize_mobile($row->meta_value);
                if ($stored_mobile === $mobile || (strlen($stored_mobile) >= 10 && substr($stored_mobile, -10) === $mobile_tail)) {
                    $account = get_userdata((int) $row->user_id);
                    if ($account) return $account->user_login;
                }
            }
        }
        return $identifier;
    }

    /** Prevent duplicate mobile numbers across KC volunteer/member records and user meta. */
    private function mobile_exists($phone) {
        global $wpdb;
        $mobile = $this->normalize_mobile($phone);
        if (!$mobile) return false;

        // Only inspect known phone meta keys. Searching every usermeta value caused
        // unrelated fields with the same digits to block legitimate registrations.
        $meta_rows = $wpdb->get_col($wpdb->prepare(
            "SELECT meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ('kc_mobile_number','billing_phone','phone') AND meta_value <> '' LIMIT 5000"
        ));
        if ($meta_rows) foreach ($meta_rows as $stored) if ($this->mobile_values_match($stored, $mobile)) return true;

        foreach ([
            ['table' => $this->table('volunteer_profiles'), 'column' => 'phone'],
            ['table' => $this->table('team_members'), 'column' => 'phone'],
            ['table' => $this->table('registration_requests'), 'column' => 'requested_phone']
        ] as $source) {
            $values = $wpdb->get_col("SELECT {$source['column']} FROM {$source['table']} WHERE {$source['column']} <> '' LIMIT 5000");
            if ($values) foreach ($values as $stored) if ($this->mobile_values_match($stored, $mobile)) return true;
        }
        return (bool) get_user_by('login', $mobile);
    }

    /**
     * Never retain the registration password in the Fluent Forms entry.
     * The raw submitted value is still available to the post-submit hook for
     * wp_insert_user(), but the saved entry response is stripped before insert.
     */
    public function remove_fluentform_password_from_entry($insert_data) {
        if (!is_array($insert_data) || !in_array(absint($insert_data['form_id'] ?? 0), [3, 4], true)) {
            return $insert_data;
        }
        if (!empty($insert_data['response']) && is_string($insert_data['response'])) {
            $response = json_decode($insert_data['response'], true);
            if (is_array($response) && array_key_exists('password', $response)) {
                unset($response['password']);
                $insert_data['response'] = wp_json_encode($response);
            }
        }
        return $insert_data;
    }

    /**
     * Convert Fluent Forms Form #3 submissions into pending KC volunteer
     * registrations. Field names are taken from the supplied Form #3 export.
     */
    public function handle_fluentform_registration($entry_id, $form_data, $form) {
        if (!is_object($form) || absint($form->id ?? 0) !== 3 || !is_array($form_data)) {
            return;
        }

        // Atomic duplicate guard: Fluent Forms hooks must not create two users.
        $lock_key = 'kc_vm_ff3_entry_' . absint($entry_id);
        if (!add_option($lock_key, 'processing', '', false)) {
            return;
        }

        $names = $form_data['names'] ?? [];
        if (!is_array($names)) {
            $names = [];
        }
        $first = sanitize_text_field($names['first_name'] ?? ($form_data['first_name'] ?? ''));
        $middle = sanitize_text_field($names['middle_name'] ?? ($form_data['middle_name'] ?? ''));
        $last = sanitize_text_field($names['last_name'] ?? ($form_data['last_name'] ?? ''));
        $name_parts = array_filter([$first, $middle, $last]);
        $name = sanitize_text_field(implode(' ', $name_parts));

        // Both current forms use Fluent Forms chained_select backed by the
        // Sarkaghat CSV: Assembly constituency, Tehsil, Panchayat, Village.
        $address_raw = $form_data['chained_select'] ?? ($form_data['address_1'] ?? []);
        $address_parts = array_values(array_unique($this->flatten_form_values($address_raw)));
        $address_text = implode(', ', $address_parts);
        $location_ids = $this->save_location_hierarchy($address_parts);

        $email = sanitize_email($form_data['email'] ?? '');
        $phone = sanitize_text_field($form_data['phone'] ?? '');
        $password = isset($form_data['password']) && is_scalar($form_data['password'])
            ? (string) $form_data['password'] : '';
        $consent = $form_data['terms-n-condition'] ?? false;
        $consent_ok = $this->consent_is_accepted($consent);

        // The form's required flags should also be enabled in Fluent Forms.
        $mobile_login = $this->normalize_mobile($phone);
        if (!$name || !$mobile_login || strlen($mobile_login) < 10 || strlen($mobile_login) > 15 || strlen($password) < 8 || strlen($password) > 15 || !$consent_ok || ($email && !is_email($email)) || ($email && email_exists($email)) || $this->mobile_exists($phone)) {
            update_option($lock_key, 'failed_validation_or_duplicate', false);
            return;
        }

        // Mobile number becomes the account login; email is optional.
        $username = $mobile_login;
        if (username_exists($username)) {
            update_option($lock_key, 'duplicate_mobile_login', false);
            return;
        }

        $user_id = wp_insert_user([
            'user_login'   => $username,
            'user_pass'    => $password,
            'user_email'   => $email ?: '',
            'display_name' => $name,
            'first_name'   => $name,
            'role'         => 'kc_pending_volunteer'
        ]);

        if (is_wp_error($user_id) || !$user_id) {
            update_option($lock_key, 'user_creation_failed', false);
            return;
        }

        $meta_map = [
            'kc_assembly_constituency' => sanitize_text_field($address_parts[0] ?? ''),
            'kc_tehsil'                => sanitize_text_field($address_parts[1] ?? ''),
            'kc_panchayat'             => sanitize_text_field($address_parts[2] ?? ''),
            'kc_village'               => sanitize_text_field($address_parts[3] ?? ''),
            'kc_address'               => sanitize_text_field($address_text),
            'kc_location_hierarchy'   => $address_parts,
            'kc_referral_code'         => sanitize_text_field(!empty($form_data['referral_code']) ? $form_data['referral_code'] : wp_unslash($_REQUEST['kc_ref'] ?? '')),
            'kc_registration_source'   => 'fluentform_3',
            'kc_mobile_number'         => $phone,
            'kc_terms_accepted'        => '1'
        ];
        foreach ($meta_map as $meta_key => $meta_value) {
            update_user_meta($user_id, $meta_key, $meta_value);
        }

        global $wpdb;
        $inserted = $wpdb->insert($this->table('registration_requests'), [
            'user_id'        => $user_id,
            'requested_name' => $name,
            'requested_phone'=> $phone,
            'status'         => 'pending',
            'created_at'     => current_time('mysql')
        ]);

        if (!$inserted) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($user_id);
            update_option($lock_key, 'registration_record_failed', false);
            return;
        }

        $this->audit(0, 'fluentform_registration', 'registration', $user_id, 'Volunteer application received from Fluent Forms Form #3');
        $admins = get_users(['role' => 'administrator', 'fields' => ['user_email']]);
        foreach ($admins as $admin) {
            if (!empty($admin->user_email)) {
                wp_mail($admin->user_email, 'New volunteer registration', 'A new volunteer registration from Fluent Forms requires review in WordPress Admin → Volunteers → Registration Requests.');
            }
        }

        update_option($lock_key, 'created_pending_user_' . absint($user_id), false);
    }

    /** Create a pending Team Member WordPress account from Fluent Forms Form #4. */
    public function handle_fluentform_member_registration($entry_id, $form_data, $form) {
        if (!is_object($form) || absint($form->id ?? 0) !== 4 || !is_array($form_data)) return;
        $volunteer_id = get_current_user_id();
        $volunteer = get_userdata($volunteer_id);
        if (!$volunteer || !in_array('kc_volunteer', (array) $volunteer->roles, true)) return;
        $lock = 'kc_vm_ff4_entry_' . absint($entry_id);
        if (!add_option($lock, 'processing', '', false)) return;
        $names = $form_data['names'] ?? [];
        $name = is_array($names) ? trim(implode(' ', array_filter([
            sanitize_text_field($names['first_name'] ?? ''), sanitize_text_field($names['middle_name'] ?? ''), sanitize_text_field($names['last_name'] ?? '')
        ]))) : sanitize_text_field($names);
        $email = sanitize_email($form_data['email'] ?? '');
        $phone = sanitize_text_field($form_data['phone'] ?? '');
        $password = isset($form_data['password']) && is_scalar($form_data['password']) ? (string) $form_data['password'] : '';
        $consent = $form_data['terms-n-condition'] ?? false;
        $consent_ok = $this->consent_is_accepted($consent);
        $mobile_login = $this->normalize_mobile($phone);
        if (!$name || !$mobile_login || strlen($mobile_login) < 10 || strlen($mobile_login) > 15 || strlen($password) < 8 || strlen($password) > 15 || !$consent_ok || ($email && !is_email($email)) || ($email && email_exists($email)) || $this->mobile_exists($phone)) {
            update_option($lock, 'failed_validation_or_duplicate', false); return;
        }
        $team = $this->get_team($volunteer_id);
        if (!$team) {
            global $wpdb;
            $wpdb->insert($this->table('teams'), ['volunteer_user_id'=>$volunteer_id,'team_name'=>'Team of '.$volunteer->display_name,'team_code'=>'KCT-'.strtoupper(wp_generate_password(7,false,false)),'status'=>'active','created_at'=>current_time('mysql')]);
            $team = $this->get_team($volunteer_id);
        }
        if (!$team) { update_option($lock, 'team_not_found', false); return; }
        $username = $mobile_login;
        if (username_exists($username)) { update_option($lock, 'duplicate_mobile_login', false); return; }
        $user_id = wp_insert_user(['user_login'=>$username,'user_pass'=>$password,'user_email'=>$email ?: '', 'display_name'=>$name,'first_name'=>$name,'role'=>'kc_pending_team_member']);
        if (is_wp_error($user_id) || !$user_id) { update_option($lock, 'user_creation_failed', false); return; }
        // Form #4 uses Fluent Forms chained_select (not address_1). Preserve
        // the selected hierarchy regardless of whether FF returns an array or JSON string.
        $address_raw = $form_data['chained_select'] ?? ($form_data['address_1'] ?? []);
        if (is_string($address_raw)) {
            $decoded_address = json_decode($address_raw, true);
            if (json_last_error() === JSON_ERROR_NONE) $address_raw = $decoded_address;
            else $address_raw = array_filter(array_map('trim', preg_split('/[,|>]/', $address_raw)));
        }
        $address_parts = array_values(array_unique($this->flatten_form_values($address_raw)));
        $address_text = implode(', ', $address_parts);

        // Repeater values can be nested arrays, depending on the Fluent Forms version.
        $family_raw = $form_data['repeater_field'] ?? [];
        $family_names = array_values(array_unique($this->flatten_form_values($family_raw)));
        $voting_members = absint($form_data['numeric_field'] ?? 0);
        $profile_image = $form_data['image-upload'] ?? ($form_data['profile_image'] ?? ($form_data['profile_photo'] ?? ($form_data['photo'] ?? '')));
        global $wpdb;
        $ok = $wpdb->insert($this->table('team_members'), [
            'team_id'=>$team->id,'full_name'=>$name,'phone'=>$phone,'email'=>$email,'user_id'=>$user_id,
            'father_name'=>sanitize_text_field($form_data['input_text'] ?? ''),'gender'=>sanitize_text_field($form_data['input_radio'] ?? ''),
            'profile_image'=>is_array($profile_image) ? wp_json_encode($profile_image) : (is_scalar($profile_image) ? esc_url_raw((string)$profile_image) : ''),
            'voting_members'=>$voting_members,'family_members'=>wp_json_encode($family_names),
            'tehsil_id'=>$location_ids['tehsil_id'],'panchayat_id'=>$location_ids['panchayat_id'],'village_id'=>$location_ids['village_id'],'location_id'=>$location_ids['location_id'],'status'=>'pending','created_at'=>current_time('mysql')
        ]);
        update_user_meta($user_id, 'kc_mobile_number', $phone);
        update_user_meta($user_id, 'kc_team_id', (int)$team->id);
        update_user_meta($user_id, 'kc_team_member_volunteer_id', $volunteer_id);
        update_user_meta($user_id, 'kc_team_member_profile_image', is_array($profile_image) ? wp_json_encode($profile_image) : (is_scalar($profile_image) ? (string)$profile_image : ''));
        update_user_meta($user_id, 'kc_team_member_address', $address_text);
        update_user_meta($user_id, 'kc_team_member_address_parts', $address_parts);
        update_user_meta($user_id, 'kc_location_hierarchy', $address_parts);
        update_user_meta($user_id, 'kc_assembly_constituency', $address_parts[0] ?? '');
        update_user_meta($user_id, 'kc_tehsil', $address_parts[1] ?? '');
        update_user_meta($user_id, 'kc_panchayat', $address_parts[2] ?? '');
        update_user_meta($user_id, 'kc_village', $address_parts[3] ?? '');
        update_user_meta($user_id, 'kc_team_member_voting_members', $voting_members);
        update_user_meta($user_id, 'kc_team_member_family_members', $family_names);
        if (!$ok) { require_once ABSPATH.'wp-admin/includes/user.php'; wp_delete_user($user_id); update_option($lock, 'member_record_failed', false); return; }
        $this->audit($volunteer_id, 'team_member_registered', 'team_member', $wpdb->insert_id, 'Member registration received; approval pending');
        wp_mail($volunteer->user_email, 'Team member registration pending', $name . ' has registered for your team and is awaiting approval.');
        $admins = get_users(['role'=>'administrator','fields'=>['user_email']]);
        foreach ($admins as $admin) if (!empty($admin->user_email)) wp_mail($admin->user_email, 'New team member registration', $name . ' registered and is awaiting approval by the Volunteer or Admin.');
        update_option($lock, 'created_pending_member_' . absint($user_id), false);
    }

    public function register_shortcodes() {
        add_shortcode('kc_volunteer_registration', [$this, 'registration_shortcode']);
        add_shortcode('kc_volunteer_login', [$this, 'volunteer_login_shortcode']);
        add_shortcode('kc_conversation_inbox', [$this, 'conversation_inbox_shortcode']);
        add_shortcode('kc_volunteer_dashboard', [$this, 'volunteer_dashboard_shortcode']);
        // Elementor hybrid dashboard components. The original full dashboard shortcode remains supported.
        add_shortcode('kc_volunteer_header', [$this, 'volunteer_header_shortcode']);
        add_shortcode('kc_volunteer_stats', [$this, 'volunteer_stats_shortcode']);
        add_shortcode('kc_volunteer_profile', [$this, 'volunteer_profile_shortcode']);
        add_shortcode('kc_volunteer_team', [$this, 'volunteer_team_shortcode']);
        add_shortcode('kc_volunteer_recent_activity', [$this, 'volunteer_recent_activity_shortcode']);
        add_shortcode('kc_volunteer_referral', [$this, 'volunteer_referral_shortcode']);
        add_shortcode('kc_my_team', [$this, 'my_team_shortcode']);
        add_shortcode('kc_team_member_dashboard', [$this, 'team_member_dashboard_shortcode']);
        add_shortcode('kc_activity_submission', [$this, 'activity_submission_shortcode']);
        add_shortcode('kc_my_activities', [$this, 'my_activities_shortcode']);
        add_shortcode('kc_activity_feed', [$this, 'activity_feed_shortcode']);
        add_shortcode('kc_reposting', [$this, 'reposting_shortcode']);
        add_shortcode('kc_admin_dashboard', [$this, 'admin_dashboard_shortcode']);
    }

    private function notice_from_query() {
        if (isset($_GET['kc_inquiry_sent'])) return '<div class="kc-notice">Inquiry submitted successfully.</div>';
        if (isset($_GET['kc_inquiry_error'])) return '<div class="kc-notice kc-notice-error">Inquiry could not be saved. Please try again.</div>';
        if (empty($_GET['kc_notice'])) return '';
        $messages = [
            'registered' => 'Your registration has been submitted. Admin approval is required before login access is enabled.',
            'member_added' => 'Team member added successfully.',
            'activity_submitted' => 'Activity submitted and sent to Admin for review.',
            'activity_membership_error' => 'Your active team membership could not be verified. Please contact your Volunteer.',
            'activity_save_error' => 'The activity could not be saved. Please try again or contact the administrator.',
            'review_saved' => 'Activity review saved.',
            'registration_updated' => 'Registration decision saved.',
            'error' => 'The request could not be completed. Please check the details and try again.'
        ];
        $key = sanitize_key(wp_unslash($_GET['kc_notice']));
        if (!isset($messages[$key])) return '';
        return '<div class="kc-notice">' . esc_html($messages[$key]) . '</div>';
    }

    private function form_nonce($action) {
        return wp_nonce_field($action, '_kc_nonce', true, false);
    }

    private function require_volunteer() {
        if (!is_user_logged_in()) return false;
        $user = wp_get_current_user();
        return in_array('kc_volunteer', (array) $user->roles, true) || current_user_can(self::CAP_ADMIN);
    }

    private function get_team($user_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('teams')} WHERE volunteer_user_id = %d", $user_id));
    }

    public function handle_portal_login() {
        $back = wp_get_referer() ?: home_url('/account-login/');
        if (!isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_portal_login')) {
            wp_safe_redirect(add_query_arg('kc_login_error', 'security', $back)); exit;
        }
        // One shared login panel: determine the destination from the authenticated account role.
        $submitted_identifier = sanitize_text_field(wp_unslash($_POST['log'] ?? ''));
        $creds = [
            'user_login' => $this->resolve_login_identifier($submitted_identifier),
            'user_password' => (string) wp_unslash($_POST['pwd'] ?? ''),
            'remember' => !empty($_POST['rememberme']),
        ];
        $user = wp_signon($creds, is_ssl());
        if (is_wp_error($user)) { wp_safe_redirect(add_query_arg('kc_login_error','invalid',$back)); exit; }
        $roles = (array) $user->roles;
        if (user_can($user, 'manage_options') || user_can($user, self::CAP_ADMIN)) {
            $dest = '/admin-dashboard/';
        } elseif (in_array('kc_volunteer', $roles, true)) {
            $dest = '/volunteer-dashboard/';
        } elseif (in_array('kc_team_member', $roles, true)) {
            $dest = '/member-dashboard/';
        } else {
            wp_logout();
            wp_safe_redirect(add_query_arg('kc_login_error','invalid',$back)); exit;
        }
        wp_safe_redirect(home_url($dest)); exit;
    }

    public function handle_frontend_lostpassword() {
        $login_url = home_url('/account-login/');
        if (!isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_frontend_lostpassword')) {
            wp_safe_redirect(add_query_arg('kc_reset_status', 'security', $login_url)); exit;
        }
        $user_login = sanitize_text_field(wp_unslash($_POST['user_login'] ?? ''));
        if ($user_login === '') {
            wp_safe_redirect(add_query_arg('kc_reset_status', 'missing', $login_url)); exit;
        }
        $resolved_login = $this->resolve_login_identifier($user_login);
        $account = is_email($user_login) ? get_user_by('email', $user_login) : get_user_by('login', $resolved_login);
        if ($account instanceof WP_User) {
            $key = get_password_reset_key($account);
            if (!is_wp_error($key) && !empty($account->user_email) && is_email($account->user_email)) {
                $reset_url = network_site_url('wp-login.php?action=rp&key=' . rawurlencode($key) . '&login=' . rawurlencode($account->user_login), 'login');
                $subject = sprintf('[%s] Password Reset', wp_specialchars_decode(get_option('blogname'), ENT_QUOTES));
                $body = "Someone requested a password reset for this account.\n\nTo set a new password, open the following link:\n\n" . $reset_url . "\n\nIf you did not request this, you can ignore this email.";
                wp_mail($account->user_email, $subject, $body);
            }
        }
        // Do not reveal whether a username or email exists.
        wp_safe_redirect(add_query_arg('kc_reset_status', 'sent', $login_url) . '#kc-forgot-password'); exit;
    }

    public function volunteer_login_shortcode() {
        if (is_user_logged_in()) {
            $u = wp_get_current_user();
            $dest = (user_can($u,self::CAP_ADMIN) || user_can($u,'manage_options')) ? '/admin-dashboard/' : (in_array('kc_volunteer',(array)$u->roles,true) ? '/volunteer-dashboard/' : '/member-dashboard/');
            return '<div class="kc-panel kc-login-already"><h2>You are already signed in.</h2><a class="kc-login-dashboard-link" href="'.esc_url(home_url($dest)).'">Open your dashboard</a></div>';
        }
        $error = sanitize_key(wp_unslash($_GET['kc_login_error'] ?? ''));
        $errors = ['invalid'=>'Mobile number, username or email, or password is incorrect.','security'=>'Security check failed. Please refresh and try again.'];
        ob_start(); ?>
        <div class="kc-login-wrap">
          <div class="kc-login-intro"><span class="kc-login-mark">KC</span><h2>Welcome to Volunteer Portal</h2><p>Sign in to continue to your workspace. Your dashboard will open automatically.</p></div>
          <?php if(isset($errors[$error])): ?><div class="kc-login-error"><?php echo esc_html($errors[$error]); ?></div><?php endif; ?>
          <form class="kc-login-form is-active" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="kc_portal_login"><?php echo $this->form_nonce('kc_portal_login'); ?>
            <label>Mobile Number, Username or Email<input type="text" name="log" required autocomplete="username"></label>
            <label>Password<input type="password" name="pwd" required autocomplete="current-password"></label>
            <div class="kc-login-options"><label><input type="checkbox" name="rememberme" value="forever"> Remember me</label><a href="#kc-forgot-password" class="kc-forgot-toggle" onclick="var p=document.getElementById('kc-forgot-password');if(p){p.hidden=false;p.scrollIntoView({behavior:'smooth',block:'center'});}return false;">Forgot Password?</a></div>
            <button class="kc-login-submit" type="submit">Login <span>→</span></button>
          </form>
          <?php $reset_status = sanitize_key(wp_unslash($_GET['kc_reset_status'] ?? '')); ?>
          <?php if ($reset_status === 'sent'): ?><div class="kc-notice">If an account matches that username or email, a password reset link has been sent.</div><?php elseif (in_array($reset_status, ['missing','security','error'], true)): ?><div class="kc-login-error"><?php echo esc_html($reset_status === 'missing' ? 'Please enter your username or email address.' : ($reset_status === 'security' ? 'Security check failed. Please refresh and try again.' : 'We could not process the request. Please try again.')); ?></div><?php endif; ?>
          <section id="kc-forgot-password" class="kc-forgot-password" <?php echo $reset_status ? '' : 'hidden'; ?>><h3>Reset Your Password</h3><p>Enter your mobile number, username or registered email. Password reset links can be sent only to an account with a registered email. If you registered without email, please contact the site administrator for password assistance.</p><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_frontend_lostpassword"><?php echo $this->form_nonce('kc_frontend_lostpassword'); ?><label>Mobile Number, Username or Email<input type="text" name="user_login" required autocomplete="username"></label><button type="submit" class="kc-login-submit">Send Reset Link</button></form></section>
          <p class="kc-login-help">Volunteer registration? <a href="<?php echo esc_url(home_url('/volunteer-registration/')); ?>">Apply here</a></p>
        </div>
        ?><script>(function(){if(window.kcSktMenuReadyV2)return;window.kcSktMenuReadyV2=true;function closest(el,sel){return el&&el.nodeType===1&&el.closest?el.closest(sel):null;}function closeMenu(shell){if(!shell)return;shell.classList.remove('kc-skt-nav-open');var toggle=shell.querySelector('.kc-skt-menu-toggle');if(toggle){toggle.setAttribute('aria-expanded','false');toggle.setAttribute('aria-label','Open navigation menu');}}document.addEventListener('click',function(e){var btn=closest(e.target,'.kc-skt-menu-toggle');if(btn){var shell=closest(btn,'.kc-admin-portal-shell');if(!shell)return;e.preventDefault();e.stopPropagation();var open=!shell.classList.contains('kc-skt-nav-open');shell.classList.toggle('kc-skt-nav-open',open);btn.setAttribute('aria-expanded',open?'true':'false');btn.setAttribute('aria-label',open?'Close navigation menu':'Open navigation menu');return;}var link=closest(e.target,'.kc-admin-portal-shell .kc-vd-sidebar a');if(link){closeMenu(closest(link,'.kc-admin-portal-shell'));return;}document.querySelectorAll('.kc-admin-portal-shell.kc-skt-nav-open').forEach(function(shell){if(!shell.contains(e.target))closeMenu(shell);});},true);document.addEventListener('keydown',function(e){if(e.key==='Escape'){document.querySelectorAll('.kc-admin-portal-shell.kc-skt-nav-open').forEach(closeMenu);}});})();</script><?php return ob_get_clean();
    }

    public function registration_shortcode() {
        if (is_user_logged_in()) return '<div class="kc-panel">You are already logged in.</div>';
        ob_start();
        echo $this->notice_from_query(); ?>
        <div class="kc-panel">
            <h2>Volunteer Registration</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="kc_register_volunteer">
                <?php echo $this->form_nonce('kc_register_volunteer'); ?>
                <label>Full name <input required name="full_name" maxlength="190"></label>
                <label>Email address <input required type="email" name="email"></label>
                <label>Mobile number <input required name="phone" maxlength="30"></label>
                <label>Create password <input required type="password" name="password" minlength="8" maxlength="15" autocomplete="new-password"></label>
                <label>District <input name="district" maxlength="190"></label>
                <label>Area / Village <input name="area" maxlength="190"></label>
                <label class="kc-consent"><input required type="checkbox" name="consent" value="1"> I agree to the website's privacy policy and volunteer registration terms.</label>
                <button type="submit">Submit Registration</button>
            </form>
        </div>
        <?php return ob_get_clean();
    }

    public function handle_registration() {
        if (!isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_register_volunteer')) {
            wp_die('Security check failed.');
        }
        $name = sanitize_text_field(wp_unslash($_POST['full_name'] ?? ''));
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $phone = sanitize_text_field(wp_unslash($_POST['phone'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (empty($_POST['consent']) || !$name || !is_email($email) || strlen($password) < 8 || strlen($password) > 15 || email_exists($email)) {
            $this->redirect_notice('error');
        }
        $username = sanitize_user(current(explode('@', $email)), true);
        if (!$username || username_exists($username)) $username = 'kcvol_' . wp_generate_password(8, false, false);
        $user_id = wp_insert_user([
            'user_login' => $username,
            'user_pass' => $password,
            'user_email' => $email,
            'display_name' => $name,
            'first_name' => $name,
            'role' => 'kc_pending_volunteer'
        ]);
        if (is_wp_error($user_id)) $this->redirect_notice('error');

        global $wpdb;
        $wpdb->insert($this->table('registration_requests'), [
            'user_id' => $user_id, 'requested_name' => $name, 'requested_phone' => $phone,
            'status' => 'pending', 'created_at' => current_time('mysql')
        ]);
        $this->audit(get_current_user_id(), 'public_registration', 'registration', $user_id, 'New volunteer application');
        $admins = get_users(['role' => 'administrator', 'fields' => ['user_email']]);
        foreach ($admins as $admin) {
            wp_mail($admin->user_email, 'New volunteer registration', 'A new volunteer registration requires review in the WordPress Admin dashboard.');
        }
        $this->redirect_notice('registered');
    }

    public function handle_add_member() {
        if (!is_user_logged_in() || !isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_add_member')) wp_die('Security check failed.');
        $user_id = get_current_user_id();
        if (!$this->require_volunteer()) wp_die('You do not have permission.');
        $name = sanitize_text_field(wp_unslash($_POST['full_name'] ?? ''));
        if (!$name) $this->redirect_notice('error');
        global $wpdb;
        $team = $this->get_team($user_id);
        if (!$team) {
            $wpdb->insert($this->table('teams'), [
                'volunteer_user_id' => $user_id,
                'team_name' => 'Team of ' . wp_get_current_user()->display_name,
                'team_code' => 'KCT-' . strtoupper(wp_generate_password(7, false, false)),
                'status' => 'active',
                'created_at' => current_time('mysql')
            ]);
            $team = $this->get_team($user_id);
        }
        $wpdb->insert($this->table('team_members'), [
            'team_id' => $team->id,
            'full_name' => $name,
            'phone' => sanitize_text_field(wp_unslash($_POST['phone'] ?? '')),
            'email' => sanitize_email(wp_unslash($_POST['email'] ?? '')),
            'status' => 'active',
            'created_at' => current_time('mysql')
        ]);
        $this->audit($user_id, 'member_added', 'team_member', $wpdb->insert_id, 'Added team member');
        $this->redirect_notice('member_added');
    }

    public function handle_submit_activity() {
        $uid = get_current_user_id();
        if (!$uid || !isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_submit_activity')) {
            wp_die('Security check failed. Please return to your dashboard and try again.');
        }

        $user = get_userdata($uid);
        $roles = $user ? (array) $user->roles : [];
        $is_member = in_array('kc_team_member', $roles, true);
        $is_volunteer = in_array('kc_volunteer', $roles, true);
        $is_admin = current_user_can(self::CAP_ADMIN) || current_user_can('manage_options');
        if (!$is_member && !$is_volunteer && !$is_admin) {
            wp_die('You do not have permission to submit an activity.');
        }

        global $wpdb;
        $team_member_id = null;
        $volunteer_owner = $uid;
        if ($is_member) {
            // Resolve the member record by the authenticated user, not by form-supplied IDs.
            // A linked active team is required, while the role check above confirms approval.
            $member = $wpdb->get_row($wpdb->prepare(
                "SELECT m.id, m.status, t.volunteer_user_id FROM {$this->table('team_members')} m INNER JOIN {$this->table('teams')} t ON t.id=m.team_id WHERE m.user_id=%d ORDER BY m.id DESC LIMIT 1",
                $uid
            ));
            if (!$member || !in_array(strtolower((string) $member->status), ['active', 'approved'], true) || (int) $member->volunteer_user_id < 1) {
                $target = add_query_arg(['kc_member_section'=>'submit_activity','kc_notice'=>'activity_membership_error'], home_url('/member-dashboard/'));
                wp_safe_redirect($target); exit;
            }
            $team_member_id = (int) $member->id;
            $volunteer_owner = (int) $member->volunteer_user_id;
        } elseif ($is_volunteer) {
            $profile_status = $wpdb->get_var($wpdb->prepare(
                "SELECT status FROM {$this->table('volunteer_profiles')} WHERE user_id=%d ORDER BY id DESC LIMIT 1", $uid
            ));
            if ($profile_status && !in_array(strtolower((string) $profile_status), ['active', 'approved'], true)) {
                wp_die('Your volunteer account is not active.');
            }
        }

        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $description = sanitize_textarea_field(wp_unslash($_POST['description'] ?? ''));
        $date = sanitize_text_field(wp_unslash($_POST['activity_date'] ?? ''));
        $valid_date = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $date);
        if ($valid_date) {
            [$year, $month, $day] = array_map('intval', explode('-', $date));
            $valid_date = checkdate($month, $day, $year);
        }
        $return_url = $is_member ? home_url('/member-dashboard/') : ($is_admin ? home_url('/admin-dashboard/') : home_url('/volunteer-dashboard/'));
        $return_args = $is_member ? ['kc_member_section'=>'submit_activity'] : ($is_admin ? ['kc_admin_section'=>'activities'] : ['kc_section'=>'submit_activity']);
        if (!$title || !$description || !$valid_date) {
            wp_safe_redirect(add_query_arg(array_merge($return_args, ['kc_notice'=>'error']), $return_url)); exit;
        }

        $visibility = sanitize_key(wp_unslash($_POST['visibility'] ?? 'team'));
        $activity_data = [
            'volunteer_user_id' => $volunteer_owner,
            'submitted_by_user_id' => $uid,
            'team_member_id' => $team_member_id,
            'title' => $title,
            'category' => sanitize_text_field(wp_unslash($_POST['category'] ?? 'Other')),
            'description' => $description,
            'activity_date' => $date,
            'people_reached' => absint($_POST['people_reached'] ?? 0),
            'status' => 'pending',
            'visibility' => $visibility === 'public' ? 'public' : 'team',
            'created_at' => current_time('mysql'),
        ];

        // Let wpdb handle nullable team_member_id correctly; an explicit %d format
        // can coerce NULL to zero on some WordPress/database combinations.
        $inserted = $wpdb->insert($this->table('activities'), $activity_data);
        $activity_id = $inserted !== false ? (int) $wpdb->insert_id : 0;
        $persisted = $activity_id ? $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->table('activities')} WHERE id=%d AND submitted_by_user_id=%d AND volunteer_user_id=%d",
            $activity_id, $uid, $volunteer_owner
        )) : 0;
        if ($inserted === false || !$activity_id || !$persisted) {
            error_log('KC Volunteer Management: activity save failed; submitter=' . absint($uid) . '; owner=' . absint($volunteer_owner) . '; db_error=' . sanitize_text_field($wpdb->last_error));
            wp_safe_redirect(add_query_arg(array_merge($return_args, ['kc_notice'=>'activity_save_error']), $return_url)); exit;
        }

        // Evidence uploads are optional. One bad file must not invalidate the saved activity.
        if (!empty($_FILES['evidence']) && !empty($_FILES['evidence']['name']) && is_array($_FILES['evidence']['name'])) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $files = $_FILES['evidence'];
            $count = min(count($files['name']), 5);
            $allowed = ['jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp', 'mp4'=>'video/mp4', 'mov'=>'video/quicktime'];
            for ($i = 0; $i < $count; $i++) {
                if (empty($files['name'][$i]) || (int) ($files['size'][$i] ?? 0) > 20 * 1024 * 1024 || (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
                $single = ['name'=>$files['name'][$i], 'type'=>$files['type'][$i] ?? '', 'tmp_name'=>$files['tmp_name'][$i] ?? '', 'error'=>$files['error'][$i], 'size'=>$files['size'][$i]];
                $check = wp_check_filetype_and_ext($single['tmp_name'], $single['name']);
                $ext = strtolower((string) ($check['ext'] ?? ''));
                if (!$ext || empty($allowed[$ext]) || $allowed[$ext] !== ($check['type'] ?? '')) continue;
                $attachment_id = media_handle_sideload($single, 0);
                if (!is_wp_error($attachment_id)) {
                    $wpdb->insert($this->table('activity_media'), ['activity_id'=>$activity_id, 'attachment_id'=>(int)$attachment_id, 'media_type'=>strpos($check['type'], 'video/') === 0 ? 'video' : 'image']);
                } else {
                    error_log('KC Volunteer Management: activity evidence upload failed; activity=' . absint($activity_id) . '; error=' . $attachment_id->get_error_message());
                }
            }
        }

        $this->audit($uid, 'activity_submitted', 'activity', $activity_id, 'Activity submitted for review');
        if ($is_member && $volunteer_owner) { $volunteer_user = get_userdata($volunteer_owner); if ($volunteer_user && !empty($volunteer_user->user_email)) wp_mail($volunteer_user->user_email, 'Team member activity awaiting approval', $user->display_name . ' submitted an activity for your approval. Please review it in your Volunteer Dashboard → Team Approvals.'); }
        $admins = get_users(['role'=>'administrator', 'fields'=>['user_email']]);
        foreach ($admins as $admin) if (!empty($admin->user_email)) wp_mail($admin->user_email, 'New activity submitted', 'A new activity has been submitted for review.');
        $return_args['kc_notice'] = 'activity_submitted';
        wp_safe_redirect(add_query_arg($return_args, $return_url)); exit;
    }

    public function handle_review_activity() {
        if (!is_user_logged_in() || !isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_review_activity')) wp_die('You do not have permission.');
        global $wpdb;
        $id = absint($_POST['activity_id'] ?? 0);
        if (!$id) $this->redirect_notice('error');
        $activity = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('activities')} WHERE id=%d", $id));
        if (!$activity) wp_die('Activity not found.');
        $uid = get_current_user_id();
        $is_admin = current_user_can(self::CAP_ADMIN) || current_user_can('manage_options');
        $is_volunteer = in_array('kc_volunteer', (array) wp_get_current_user()->roles, true);
        // A Volunteer may review only activities submitted by members assigned to that Volunteer.
        $is_assigned_member_activity = $is_volunteer && (int)$activity->volunteer_user_id === $uid && (int)$activity->submitted_by_user_id !== $uid && !empty($activity->team_member_id);

        // Visibility is an Admin-only setting and can be changed without altering approval status.
        if (isset($_POST['save_visibility'])) {
            if (!$is_admin) wp_die('Only an Admin can change activity visibility.');
            $visibility = sanitize_key(wp_unslash($_POST['visibility'] ?? ''));
            if (!in_array($visibility, ['public', 'team'], true)) $this->redirect_notice('error');
            $saved = $wpdb->update($this->table('activities'), ['visibility' => $visibility], ['id' => $id]);
            if ($saved === false) wp_die('The activity visibility could not be saved.');
            $this->audit($uid, 'activity_visibility_updated', 'activity', $id, 'Visibility: ' . $visibility);
            $back = wp_get_referer() ?: home_url('/admin-dashboard/?kc_admin_section=activities');
            wp_safe_redirect(add_query_arg('kc_notice', 'visibility_saved', $back)); exit;
        }

        $status = sanitize_key(wp_unslash($_POST['status'] ?? ''));
        if (!in_array($status, ['approved', 'rejected', 'changes_requested'], true)) $this->redirect_notice('error');
        if (!$is_admin && (!$is_assigned_member_activity || !in_array($status, ['approved', 'rejected'], true))) wp_die('You cannot review this activity.');
        $saved = $wpdb->update($this->table('activities'), [
            'status' => $status,
            'admin_comment' => sanitize_textarea_field(wp_unslash($_POST['admin_comment'] ?? '')),
            'reviewed_by' => $uid,
            'reviewed_at' => current_time('mysql')
        ], ['id' => $id]);
        if ($saved === false) wp_die('The activity decision could not be saved.');
        $this->audit($uid, 'activity_reviewed', 'activity', $id, 'Status: ' . $status);
        $back = wp_get_referer() ?: ($is_admin ? home_url('/admin-dashboard/?kc_admin_section=activities') : home_url('/volunteer-dashboard/?kc_section=approvals'));
        wp_safe_redirect(add_query_arg('kc_notice', 'review_saved', $back)); exit;
    }

    public function handle_review_inquiry() {
        if (!is_user_logged_in() || !isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_review_inquiry')) wp_die('Security check failed.');
        global $wpdb;
        $id = absint($_POST['inquiry_id'] ?? 0);
        $status = sanitize_key(wp_unslash($_POST['status'] ?? ''));
        if (!$id || !in_array($status, ['approved', 'rejected'], true)) wp_die('Invalid inquiry decision.');
        $inquiry = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('inquiries')} WHERE id=%d", $id));
        if (!$inquiry) wp_die('Inquiry not found.');
        $uid = get_current_user_id();
        $is_admin = current_user_can(self::CAP_ADMIN) || current_user_can('manage_options');
        $is_volunteer = in_array('kc_volunteer', (array) wp_get_current_user()->roles, true) && (int)$inquiry->volunteer_user_id === $uid;
        if (!$is_admin && !$is_volunteer) wp_die('You cannot review this inquiry.');
        $saved = $wpdb->update($this->table('inquiries'), [
            'status' => $status,
            'review_comment' => sanitize_textarea_field(wp_unslash($_POST['review_comment'] ?? '')),
            'reviewed_by' => $uid,
            'reviewed_at' => current_time('mysql')
        ], ['id' => $id]);
        if ($saved === false) wp_die('The inquiry decision could not be saved.');
        $this->audit($uid, 'inquiry_reviewed', 'inquiry', $id, 'Status: ' . $status);
        $back = wp_get_referer() ?: home_url('/volunteer-dashboard/?kc_section=approvals');
        wp_safe_redirect(add_query_arg('kc_notice', 'review_saved', $back)); exit;
    }

    public function handle_update_registration() {
        if (!current_user_can(self::CAP_ADMIN) || !isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_update_registration')) wp_die('You do not have permission.');
        global $wpdb;
        $id = absint($_POST['request_id'] ?? 0);
        $status = sanitize_key(wp_unslash($_POST['status'] ?? ''));
        $request = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('registration_requests')} WHERE id = %d", $id));
        if (!$request || !in_array($status, ['approved', 'rejected'], true)) $this->redirect_notice('error');
        $user = get_userdata((int) $request->user_id);
        if (!$user) $this->redirect_notice('error');

        // Make approval idempotent: repeated clicks or a browser retry must not
        // create duplicate volunteer profiles or teams.
        if ($status === 'approved') {
            $hierarchy=get_user_meta((int)$request->user_id,'kc_location_hierarchy',true);
            if(!is_array($hierarchy)||!$hierarchy)$hierarchy=[get_user_meta((int)$request->user_id,'kc_assembly_constituency',true),get_user_meta((int)$request->user_id,'kc_tehsil',true),get_user_meta((int)$request->user_id,'kc_panchayat',true),get_user_meta((int)$request->user_id,'kc_village',true)];
            $location_ids=$this->save_location_hierarchy($hierarchy);
            $profile = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$this->table('volunteer_profiles')} WHERE user_id=%d LIMIT 1", (int) $request->user_id));
            if ($profile) {
                $profile_saved = $wpdb->update($this->table('volunteer_profiles'), [
                    'phone' => $request->requested_phone,
                    'tehsil_id'=>$location_ids['tehsil_id'],'panchayat_id'=>$location_ids['panchayat_id'],'village_id'=>$location_ids['village_id'],'location_id'=>$location_ids['location_id'],
                    'status' => 'active',
                    'updated_at' => current_time('mysql')
                ], ['user_id' => (int) $request->user_id]);
                if ($profile_saved === false) $this->redirect_notice('error');
            } else {
                $profile_saved = $wpdb->insert($this->table('volunteer_profiles'), [
                    'user_id' => (int) $request->user_id,
                    'volunteer_code' => 'KCV-' . strtoupper(wp_generate_password(8, false, false)),
                    'phone' => $request->requested_phone,
                    'tehsil_id'=>$location_ids['tehsil_id'],'panchayat_id'=>$location_ids['panchayat_id'],'village_id'=>$location_ids['village_id'],'location_id'=>$location_ids['location_id'],
                    'status' => 'active',
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql')
                ]);
                if (!$profile_saved) $this->redirect_notice('error');
            }

            $team = $wpdb->get_row($wpdb->prepare("SELECT id FROM {$this->table('teams')} WHERE volunteer_user_id=%d LIMIT 1", (int) $request->user_id));
            if (!$team) {
                $team_saved = $wpdb->insert($this->table('teams'), [
                    'volunteer_user_id' => (int) $request->user_id,
                    'team_name' => 'Team of ' . $request->requested_name,
                    'team_code' => 'KCT-' . strtoupper(wp_generate_password(7, false, false)),
                    'status' => 'active',
                    'created_at' => current_time('mysql')
                ]);
                if (!$team_saved) $this->redirect_notice('error');
            } else {
                $team_saved = $wpdb->update($this->table('teams'), ['status' => 'active'], ['id' => (int) $team->id]);
                if ($team_saved === false) $this->redirect_notice('error');
            }
        }

        $updated = $wpdb->update($this->table('registration_requests'), [
            'status' => $status,
            'reviewed_at' => current_time('mysql')
        ], ['id' => $id]);
        if ($updated === false) $this->redirect_notice('error');
        $saved_status = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$this->table('registration_requests')} WHERE id=%d", $id));
        if ($saved_status !== $status) $this->redirect_notice('error');

        // Change the WordPress role only after the request status is confirmed in DB.
        $user = new WP_User((int) $request->user_id);
        if ($status === 'approved') {
            $user->set_role('kc_volunteer');
            if (!empty($user->user_email)) wp_mail($user->user_email, 'Volunteer registration approved', 'Your volunteer registration has been approved. You can now log in to the website.');
        } else {
            $user->set_role('kc_pending_volunteer');
            if (!empty($user->user_email)) wp_mail($user->user_email, 'Volunteer registration update', 'Your volunteer registration was not approved. Please contact the website administrator for further information.');
        }
        $this->audit(get_current_user_id(), 'registration_reviewed', 'registration', $id, 'Status: ' . $status);
        $this->redirect_notice('registration_updated');
    }

    private function redirect_notice($notice) {
        $url = wp_get_referer();
        if (!$url) $url = home_url('/');
        wp_safe_redirect(add_query_arg('kc_notice', $notice, $url));
        exit;
    }

    private function audit($actor, $action, $type, $object_id, $details) {
        global $wpdb;
        $wpdb->insert($this->table('audit_logs'), [
            'actor_user_id' => absint($actor), 'action' => sanitize_key($action),
            'object_type' => sanitize_key($type), 'object_id' => absint($object_id),
            'details' => sanitize_textarea_field($details), 'created_at' => current_time('mysql')
        ]);
    }

    private function wrap_portal_page($content, $active = 'dashboard') {
        if (!is_user_logged_in()) return $content;
        $uid = get_current_user_id(); $user = wp_get_current_user();
        $is_admin = current_user_can(self::CAP_ADMIN) || current_user_can('manage_options');
        if (!$is_admin && !$this->require_volunteer()) return $content;
        $logout = wp_logout_url(home_url('/account-login/'));
        $dashboard_url = $is_admin ? home_url('/admin-dashboard/') : home_url('/volunteer-dashboard/');
        $items = $is_admin ? [
            'dashboard'=>['Dashboard', $dashboard_url],
            'volunteers'=>['Manage Volunteers', add_query_arg('kc_admin_section','volunteers',$dashboard_url)],
            'members'=>['Team Members', add_query_arg('kc_admin_section','members',$dashboard_url)],
            'activities'=>['Activity Reviews', add_query_arg('kc_admin_section','activities',$dashboard_url)],
            'inquiries'=>['Team Member Inquiries', add_query_arg('kc_admin_section','inquiries',$dashboard_url)],
            'registrations'=>['Registration Requests', add_query_arg('kc_admin_section','registrations',$dashboard_url)],
            'reports'=>['Reports', add_query_arg('kc_admin_section','reports',$dashboard_url)],
            'reposting'=>['Reposting Page', add_query_arg('kc_admin_section','reposting',$dashboard_url)],
        ] : [
            'dashboard'=>['Dashboard', $dashboard_url],
            'profile'=>['My Profile', add_query_arg('kc_section','profile',$dashboard_url)],
            'registration'=>['Registration', add_query_arg('kc_section','registration',$dashboard_url)],
            'team'=>['My Team', add_query_arg('kc_section','team', $dashboard_url)],
            'activity'=>['My Activity', add_query_arg('kc_section','activity',$dashboard_url)],
            'history'=>['Registration History', add_query_arg('kc_section','history',$dashboard_url)],
            'reposting'=>['Reposting Page', home_url('/reposting/')],
        ];
        $brand = $is_admin
            ? '<span class="kc-skt-mark" aria-hidden="true"><i></i><i></i><i></i></span><span class="kc-vd-brand-copy"><strong>SKT Vikas</strong><small>Together for a Better Tomorrow</small></span>'
            : '<span class="kc-vd-brand-name">Volunteer Portal</span>';
        if ($is_admin && $active === 'team') $active = 'members';
        if ($is_admin && $active === 'history') $active = 'activities';
        ob_start(); ?>
        <div class="kc-vd-shell kc-vd-page-shell <?php echo $is_admin ? 'kc-admin-portal-shell' : ''; ?>">
          <header class="kc-vd-topbar"><div class="kc-vd-brand"><?php echo $brand; ?></div><div class="kc-vd-user"><?php echo get_avatar($uid,42,'',$user->display_name,['class'=>'kc-vd-avatar']); ?><div class="kc-vd-user-meta"><span><?php echo esc_html($user->display_name); ?></span></div></div></header>
          <div class="kc-vd-layout"><aside class="kc-vd-sidebar" aria-label="Portal navigation">
          <?php foreach ($items as $key=>$item): ?><a class="<?php echo $active===$key?'is-active':''; ?>" href="<?php echo esc_url($item[1]); ?>"><span><?php echo esc_html(['dashboard'=>'▦','profile'=>'♙','registration'=>'↗','team'=>'♧','history'=>'▤','activity'=>'◷','volunteers'=>'♙','members'=>'♧','activities'=>'◷','inquiries'=>'✉','registrations'=>'✓','reports'=>'▥','reposting'=>'↗','settings'=>'⚙'][$key] ?? '•'); ?></span><?php echo esc_html($item[0]); ?></a><?php endforeach; ?>
          <a href="<?php echo esc_url($logout); ?>"><span>⇥</span>Logout</a></aside><?php if($is_admin): ?><nav class="kc-skt-mobile-nav" aria-label="Admin dashboard navigation"><?php foreach(['dashboard','volunteers','members','activities','reports','logout'] as $mobile_key): $mobile_item=$mobile_key==='logout'?['Logout',$logout]:$items[$mobile_key]; $mobile_svg=['dashboard'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>','volunteers'=>'<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>','members'=>'<path d="M20 21v-2a4 4 0 0 0-4-4h-3"/><circle cx="10" cy="7" r="4"/><path d="m16 19 2 2 4-4"/>','activities'=>'<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 3v4m8-4v4M8 12h8m-8 4h5"/><path d="m8 16 1.5 1.5L12 15"/>','reports'=>'<path d="M3 3v18h18"/><path d="m7 14 4-4 3 3 6-7"/><path d="M17 6h3v3"/>','logout'=>'<path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/>'][$mobile_key]; ?><a class="<?php echo $active===$mobile_key?'is-active':''; ?>" href="<?php echo esc_url($mobile_item[1]); ?>" aria-label="<?php echo esc_attr($mobile_item[0]); ?>" title="<?php echo esc_attr($mobile_item[0]); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><?php echo $mobile_svg; ?></svg></a><?php endforeach; ?></nav><?php endif; ?><main class="kc-vd-main"><?php echo $content; ?></main></div></div>
        <?php return ob_get_clean();
    }

    public function volunteer_dashboard_shortcode() {
        if (!$this->require_volunteer()) {
            return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        }
        global $wpdb;
        $uid = get_current_user_id();
        $user = wp_get_current_user();
        $team = $this->get_team($uid);
        $team_id = $team ? (int) $team->id : 0;

        $members = $team_id ? (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('team_members')} WHERE team_id = %d AND status = 'active'", $team_id
        )) : 0;
        $activities = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE volunteer_user_id = %d OR submitted_by_user_id = %d", $uid, $uid
        ));
        $approved = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE (volunteer_user_id = %d OR submitted_by_user_id = %d) AND status = 'approved'", $uid, $uid
        ));
        $pending = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE (volunteer_user_id = %d OR submitted_by_user_id = %d) AND status = 'pending'", $uid, $uid
        ));
        $team_rows = $team_id ? $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table('team_members')} WHERE team_id = %d ORDER BY created_at DESC, id DESC LIMIT 5", $team_id
        )) : [];
        $activity_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table('activities')} WHERE volunteer_user_id = %d OR submitted_by_user_id = %d ORDER BY created_at DESC LIMIT 5", $uid, $uid
        ));
        // Ten achievement stages; only active/approved members are counted above.
        // Stage 1 = 0-100, Stage 2 = 101-200 ... Stage 10 = 901+.
        $stage = min(10, max(1, (int) ceil(max(1, $members) / 100)));
        $stage_start = ($stage - 1) * 100;
        $stage_progress = ($stage === 10 && $members >= 1000)
            ? 100
            : min(100, max(0, (($members - $stage_start) / 100) * 100));
        $frame_classes = [
            1 => 'kc-frame-stage-1', 2 => 'kc-frame-stage-2',
            3 => 'kc-frame-stage-3', 4 => 'kc-frame-stage-4',
            5 => 'kc-frame-stage-5', 6 => 'kc-frame-stage-6',
            7 => 'kc-frame-stage-7', 8 => 'kc-frame-stage-8',
            9 => 'kc-frame-stage-9', 10 => 'kc-frame-stage-10'
        ];
        $frame_names = [1=>'Black',2=>'Dark Black',3=>'Medium Black',4=>'Light Black',5=>'White',6=>'Silver',7=>'Gold',8=>'Blue Diamond',9=>'Crystal',10=>'Diamond'];
        $frame_class = $frame_classes[$stage];
        $frame_name = $frame_names[$stage];
        $volunteer_photo = get_user_meta($uid, 'kc_profile_photo', true);
        if (!$volunteer_photo) $volunteer_photo = get_avatar_url($uid, ['size'=>400]);

        $team_url = add_query_arg('kc_section', 'team', home_url('/volunteer-dashboard/'));
        $activity_url = add_query_arg('kc_section', 'activity', home_url('/volunteer-dashboard/'));
        $submit_url = add_query_arg('kc_section', 'submit_activity', home_url('/volunteer-dashboard/'));
        $registration_url = $this->get_volunteer_referral_url($uid);
        $logout_url = wp_logout_url(home_url('/account-login/'));
        $section = isset($_GET['kc_section']) ? sanitize_key(wp_unslash($_GET['kc_section'])) : 'dashboard';
        $allowed_sections = ['dashboard', 'profile', 'registration', 'team', 'activity', 'submit_activity', 'history', 'approvals', 'activity_approvals', 'inquiry_approvals'];
        if (!in_array($section, $allowed_sections, true)) $section = 'dashboard';
        $dashboard_url = home_url('/volunteer-dashboard/');
        $section_url = function($key) use ($dashboard_url) { return add_query_arg('kc_section', $key, $dashboard_url); };
        $avatar = $volunteer_photo ? '<img class="kc-vd-avatar" src="' . esc_url($volunteer_photo) . '" alt="' . esc_attr($user->display_name) . '">' : get_avatar($uid, 42, '', $user->display_name, ['class' => 'kc-vd-avatar']);
        $brand = get_custom_logo();
        if (!$brand) {
            $brand = '<a href="' . esc_url(home_url('/')) . '"><span class="kc-vd-brand-name">' . esc_html(get_bloginfo('name')) . '</span></a>';
        }

        ob_start();
        echo $this->notice_from_query();
        ?>
        <div class="kc-vd-shell kc-admin-portal-shell kc-volunteer-modern-shell">
            <header class="kc-vd-topbar">
                
                <div class="kc-vd-brand"><?php echo wp_kses_post($brand); ?><span class="kc-vd-brand-fallback">Volunteer Network</span></div>
                <div class="kc-vd-user"><?php echo $avatar; ?><div class="kc-vd-user-meta"><span><?php echo esc_html($user->display_name); ?></span></div></div>
            </header>
            <div class="kc-vd-layout">
                <aside class="kc-vd-sidebar" aria-label="Volunteer dashboard navigation">
                    <a class="<?php echo $section === 'dashboard' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('dashboard')); ?>"><span>▦</span>Dashboard</a>
                    <a class="<?php echo $section === 'profile' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('profile')); ?>"><span>♙</span>My Profile</a>
                    <a class="<?php echo $section === 'registration' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('registration')); ?>"><span>↗</span>Registration</a>
                    <a class="<?php echo $section === 'team' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('team')); ?>"><span>♧</span>My Team</a>
                    <a class="<?php echo $section === 'activity' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('activity')); ?>"><span>◷</span>My Activity</a>
                    <a class="<?php echo in_array($section, ['approvals','activity_approvals'], true) ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('activity_approvals')); ?>"><span>✓</span>Activity Approvals <b class="kc-approval-nav-count"><?php echo esc_html(number_format_i18n((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table('activities')} WHERE volunteer_user_id=%d AND submitted_by_user_id<>%d AND team_member_id IS NOT NULL AND status='pending'", $uid, $uid)))); ?></b></a>
                    <a class="<?php echo $section === 'inquiry_approvals' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('inquiry_approvals')); ?>"><span>✉</span>Inquiry Approvals <b class="kc-approval-nav-count"><?php echo esc_html(number_format_i18n((int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table('inquiries')} WHERE volunteer_user_id=%d AND status='pending'", $uid)))); ?></b></a>
                    <a class="<?php echo $section === 'history' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('history')); ?>"><span>▤</span>Registration History</a>
                    <a href="<?php echo esc_url($logout_url); ?>"><span>⇥</span>Logout</a>
                </aside>
                <nav class="kc-skt-mobile-nav" aria-label="Volunteer dashboard navigation">
                    <?php $vol_mobile = ['dashboard'=>['⌂','Dashboard'],'profile'=>['♙','My Profile'],'team'=>['♧','My Team'],'activity'=>['◷','My Activity'],'activity_approvals'=>['✓','Approvals']]; foreach ($vol_mobile as $mobile_key=>$mobile_data): $mobile_active = $mobile_key==='activity_approvals' ? in_array($section,['approvals','activity_approvals'],true) : $section===$mobile_key; ?>
                    <a class="<?php echo $mobile_active?'is-active':''; ?>" href="<?php echo esc_url($section_url($mobile_key)); ?>" aria-label="<?php echo esc_attr($mobile_data[1]); ?>" title="<?php echo esc_attr($mobile_data[1]); ?>"><span aria-hidden="true"><?php echo esc_html($mobile_data[0]); ?></span></a>
                    <?php endforeach; ?>
                    <a class="kc-mobile-logout" href="<?php echo esc_url($logout_url); ?>" aria-label="Logout" title="Logout"><span aria-hidden="true">⇥</span></a>
                </nav>
                <main class="kc-vd-main">
                    <?php if ($section === 'profile'): ?>
                        <?php echo $this->volunteer_profile_shortcode(false); ?>
                    <?php elseif ($section === 'team'): ?>
                        <?php echo $this->my_team_shortcode(false); ?>
                    <?php elseif ($section === 'registration'): ?>
                        <section class="kc-vd-welcome"><div><div class="kc-vd-eyebrow">VOLUNTEER PORTAL</div><h2>Registration</h2><p>Share this registration link with people who want to join as Volunteers.</p></div></section>
                        <section class="kc-vd-card kc-vd-link-card"><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">↗</span><h3>Volunteer Registration Link</h3></div><div class="kc-vd-link-row"><input type="text" readonly value="<?php echo esc_attr($registration_url); ?>" aria-label="Volunteer registration page link"><button type="button" class="kc-vd-copy" data-copy-url="<?php echo esc_attr($registration_url); ?>">▣ Copy Link</button></div><p class="kc-vd-note">Share this personal referral link. Volunteer registration requires Admin approval.</p><?php echo $this->referral_share_links($registration_url); ?><p><a class="kc-button" href="<?php echo esc_url($registration_url); ?>" target="_blank" rel="noopener">Open Registration Form</a></p></section>
                    <?php elseif ($section === 'activity'): ?>
                        <?php echo $this->my_activities_shortcode(false); ?>
                    <?php elseif ($section === 'activity_approvals'): ?>
                        <?php
                        $approval_activities = $wpdb->get_results($wpdb->prepare("SELECT a.*, su.display_name AS submitter_name, vu.display_name AS volunteer_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} su ON su.ID=a.submitted_by_user_id LEFT JOIN {$wpdb->users} vu ON vu.ID=a.volunteer_user_id WHERE a.volunteer_user_id=%d AND a.submitted_by_user_id<>%d AND a.team_member_id IS NOT NULL AND a.status='pending' ORDER BY a.created_at DESC", $uid, $uid));
                        ?>
                        <section class="kc-vd-card kc-approval-section"><div class="kc-approval-section-head"><div><span class="kc-vd-eyebrow">REVIEW REQUIRED</span><h2>Activity Approvals</h2><p>Team Member द्वारा सबमिट की गई गतिविधियों को यहाँ जाँचें और Approve या Reject करें।</p></div><span class="kc-approval-total"><?php echo esc_html(number_format_i18n(count((array)$approval_activities))); ?> Pending</span></div><div class="kc-feed-list"><?php if ($approval_activities): foreach ($approval_activities as $approval_activity) echo $this->render_activity_review_card($approval_activity); else: ?><p class="kc-vd-empty">अभी कोई Activity approval के लिए Pending नहीं है।</p><?php endif; ?></div></section>
                    <?php elseif ($section === 'inquiry_approvals'): ?>
                        <?php
                        $approval_inquiries = $wpdb->get_results($wpdb->prepare("SELECT i.*, mu.display_name AS member_name, vu.display_name AS volunteer_name FROM {$this->table('inquiries')} i LEFT JOIN {$wpdb->users} mu ON mu.ID=i.member_user_id LEFT JOIN {$wpdb->users} vu ON vu.ID=i.volunteer_user_id WHERE i.volunteer_user_id=%d AND i.status='pending' ORDER BY i.created_at DESC", $uid));
                        ?>
                        <section class="kc-vd-card kc-approval-section"><div class="kc-approval-section-head"><div><span class="kc-vd-eyebrow">REVIEW REQUIRED</span><h2>Inquiry Approvals</h2><p>Team Member द्वारा भेजी गई पूछताछ को यहाँ जाँचें और Approve या Reject करें।</p></div><span class="kc-approval-total"><?php echo esc_html(number_format_i18n(count((array)$approval_inquiries))); ?> Pending</span></div><?php if ($approval_inquiries): foreach ($approval_inquiries as $approval_inquiry) echo $this->render_inquiry_feed_post($approval_inquiry); else: ?><p class="kc-vd-empty">अभी कोई Inquiry approval के लिए Pending नहीं है।</p><?php endif; ?></section>
                    <?php elseif ($section === 'approvals'): ?>
                        <?php
                        $approval_activities = $wpdb->get_results($wpdb->prepare("SELECT a.*, su.display_name AS submitter_name, vu.display_name AS volunteer_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} su ON su.ID=a.submitted_by_user_id LEFT JOIN {$wpdb->users} vu ON vu.ID=a.volunteer_user_id WHERE a.volunteer_user_id=%d AND a.submitted_by_user_id<>%d AND a.team_member_id IS NOT NULL AND a.status='pending' ORDER BY a.created_at DESC", $uid, $uid));
                        $approval_inquiries = $wpdb->get_results($wpdb->prepare("SELECT i.*, mu.display_name AS member_name, vu.display_name AS volunteer_name FROM {$this->table('inquiries')} i LEFT JOIN {$wpdb->users} mu ON mu.ID=i.member_user_id LEFT JOIN {$wpdb->users} vu ON vu.ID=i.volunteer_user_id WHERE i.volunteer_user_id=%d AND i.status='pending' ORDER BY i.created_at DESC", $uid));
                        ?>
                        <section class="kc-vd-card"><h2>Pending Team Member Activity Approvals</h2><div class="kc-feed-list"><?php if ($approval_activities): foreach ($approval_activities as $approval_activity) echo $this->render_activity_review_card($approval_activity); else: ?><p class="kc-vd-empty">No activities waiting for your approval.</p><?php endif; ?></div></section>
                        <section class="kc-vd-card"><h2>Pending Team Member Inquiry Approvals</h2><?php if ($approval_inquiries): foreach ($approval_inquiries as $approval_inquiry) echo $this->render_inquiry_feed_post($approval_inquiry); else: ?><p class="kc-vd-empty">No inquiries waiting for your approval.</p><?php endif; ?></section>
                    <?php elseif ($section === 'submit_activity'): ?>
                        <?php echo $this->activity_submission_shortcode(false); ?>
                    <?php elseif ($section === 'reposting'): ?>
                        <?php echo $this->reposting_shortcode(false); ?>
                    <?php elseif ($section === 'history'): ?>
                        <?php echo $this->volunteer_registration_history_shortcode(); ?>
                    <?php else: ?>
                    <?php
                    $dashboard_pending_activities = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table('activities')} WHERE volunteer_user_id=%d AND submitted_by_user_id<>%d AND team_member_id IS NOT NULL AND status='pending'", $uid, $uid));
                    $dashboard_pending_inquiries = (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table('inquiries')} WHERE volunteer_user_id=%d AND status='pending'", $uid));
                    ?>
                    <section class="kc-approval-dashboard-shortcuts">
                      <a class="kc-approval-shortcut" href="<?php echo esc_url($section_url('activity_approvals')); ?>"><span class="kc-approval-shortcut-icon">✓</span><span><strong>Activity Approvals</strong><small>Team Member activities awaiting your review</small></span><b><?php echo esc_html(number_format_i18n($dashboard_pending_activities)); ?></b></a>
                      <a class="kc-approval-shortcut" href="<?php echo esc_url($section_url('inquiry_approvals')); ?>"><span class="kc-approval-shortcut-icon">✉</span><span><strong>Inquiry Approvals</strong><small>Team Member inquiries awaiting your review</small></span><b><?php echo esc_html(number_format_i18n($dashboard_pending_inquiries)); ?></b></a>
                    </section>
                    <section class="kc-vd-card kc-volunteer-rank-card"><div class="kc-volunteer-rank-profile <?php echo esc_attr($frame_class); ?>"><img src="<?php echo esc_url($volunteer_photo); ?>" alt="Volunteer profile"></div><div class="kc-volunteer-rank-info"><span class="kc-vd-note">VOLUNTEER ACHIEVEMENT</span><h3>Stage <?php echo esc_html($stage); ?></h3><p><?php echo esc_html(number_format_i18n($members)); ?> approved team members</p><div class="kc-stage-track"><span style="width:<?php echo esc_attr($stage_progress); ?>%"></span></div><small><?php echo $stage >= 10 && $members >= 1000 ? 'Maximum stage achieved' : esc_html(number_format_i18n(max(0,100-($members-$stage_start)))).' members to next stage'; ?> · <?php echo esc_html(number_format_i18n((int)round($stage_progress))); ?>% complete</small></div></section>
                    <section class="kc-vd-stats" aria-label="Volunteer statistics">
                        <article class="kc-vd-stat kc-vd-blue"><span class="kc-vd-stat-icon">♧</span><span class="kc-vd-stat-label">Total Members</span><strong><?php echo esc_html(number_format_i18n($members)); ?></strong></article>
                        <article class="kc-vd-stat kc-vd-orange"><span class="kc-vd-stat-icon">▤</span><span class="kc-vd-stat-label">Activities Submitted</span><strong><?php echo esc_html(number_format_i18n($activities)); ?></strong></article>
                        <article class="kc-vd-stat kc-vd-green"><span class="kc-vd-stat-icon">✓</span><span class="kc-vd-stat-label">Approved</span><strong><?php echo esc_html(number_format_i18n($approved)); ?></strong></article>
                        <article class="kc-vd-stat kc-vd-red"><span class="kc-vd-stat-icon">◷</span><span class="kc-vd-stat-label">Pending</span><strong><?php echo esc_html(number_format_i18n($pending)); ?></strong></article>
                    </section>
                    <section class="kc-vd-card kc-vd-link-card">
                        <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">↗</span><h3>Volunteer Registration Link</h3></div>
                        <div class="kc-vd-link-row"><input type="text" readonly value="<?php echo esc_attr($registration_url); ?>" aria-label="Volunteer registration page link"><button type="button" class="kc-vd-copy" data-copy-url="<?php echo esc_attr($registration_url); ?>">▣ Copy Link</button></div>
                        <p class="kc-vd-note">Share your personal referral link. Volunteer registration approval is handled by the Admin.</p><?php echo $this->referral_share_links($registration_url); ?>
                        <div class="kc-vd-share"><span>Quick links:</span><a href="<?php echo esc_url($team_url); ?>">My Team</a><a href="<?php echo esc_url($submit_url); ?>">Submit Activity</a></div>
                    </section>
                    <section class="kc-vd-card">
                        <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">♧</span><h3>My Team</h3><a class="kc-vd-view-all" href="<?php echo esc_url($team_url); ?>">View All →</a></div>
                        <div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Name</th><th>Mobile</th><th>Voting Members</th><th>Registration Date</th><th>Status</th></tr></thead><tbody>
                        <?php if ($team_rows): foreach ($team_rows as $member): ?>
                            <tr><td><?php echo esc_html($member->full_name); ?></td><td><?php echo esc_html($member->phone ?: '—'); ?></td><td><?php echo number_format_i18n((int)$member->voting_members); ?></td><td><?php echo esc_html(mysql2date(get_option('date_format'), $member->created_at)); ?></td><td><span class="kc-vd-status is-<?php echo esc_attr(sanitize_html_class($member->status)); ?>"><?php echo esc_html(ucfirst($member->status)); ?></span></td></tr>
                        <?php endforeach; else: ?><tr><td colspan="5" class="kc-vd-empty">No team members added yet. <a href="<?php echo esc_url($team_url); ?>">Add your first member</a>.</td></tr><?php endif; ?>
                        </tbody></table></div>
                    </section>
                    <?php $pending_members = $team_id ? $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table('team_members')} WHERE team_id=%d AND status='pending' ORDER BY created_at ASC", $team_id)) : []; ?>
                    <section class="kc-vd-card kc-vd-pending-approvals">
                        <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">✓</span><h3>Pending Team Member Approvals</h3><span class="kc-vd-view-all"><?php echo esc_html(number_format_i18n(count($pending_members))); ?> pending</span></div>
                        <?php if ($pending_members): ?><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Name</th><th>Phone</th><th>Email</th><th>Submitted</th><th>Decision</th></tr></thead><tbody><?php foreach ($pending_members as $pending_member): ?><tr><td><?php echo esc_html($pending_member->full_name); ?></td><td><?php echo esc_html($pending_member->phone ?: '—'); ?></td><td><?php echo esc_html($pending_member->email ?: '—'); ?></td><td><?php echo esc_html(mysql2date(get_option('date_format'), $pending_member->created_at)); ?></td><td><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_review_member"><input type="hidden" name="member_id" value="<?php echo esc_attr($pending_member->id); ?>"><?php echo $this->form_nonce('kc_review_member'); ?><button class="kc-button" name="status" value="active" type="submit">Approve</button> <button class="kc-button kc-button-muted" name="status" value="rejected" type="submit">Reject</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="kc-vd-empty">No pending team member approvals.</p><?php endif; ?>
                    </section>
                    <section class="kc-vd-card">
                        <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">◷</span><h3>Recent Activity</h3><a class="kc-vd-view-all" href="<?php echo esc_url($activity_url); ?>">View All →</a></div>
                        <div class="kc-vd-activity-list">
                        <?php if ($activity_rows): foreach ($activity_rows as $activity):
                            $state = sanitize_html_class($activity->status);
                            $status_text = ucwords(str_replace('_', ' ', $activity->status)); ?>
                            <div class="kc-vd-activity"><span class="kc-vd-activity-dot is-<?php echo esc_attr($state); ?>">•</span><div class="kc-vd-activity-text"><strong><?php echo esc_html($activity->title); ?></strong><span><?php echo esc_html($status_text); ?></span><?php echo $this->render_thread('activity',(int)$activity->id); ?></div><time><?php echo esc_html(mysql2date(get_option('date_format') . ', ' . get_option('time_format'), $activity->created_at)); ?></time></div>
                        <?php endforeach; else: ?><p class="kc-vd-empty">No activity submitted yet. <a href="<?php echo esc_url($submit_url); ?>">Submit your first activity</a>.</p><?php endif; ?>
                        </div>
                    </section>
                    <?php echo $this->conversation_inbox_shortcode(); ?>
                    <?php endif; ?>
                </main>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function volunteer_registration_history_shortcode() {
        if (!$this->require_volunteer()) return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        global $wpdb;
        $team = $this->get_team(get_current_user_id());
        $rows = $team ? $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table('team_members')} WHERE team_id = %d ORDER BY created_at DESC, id DESC", $team->id
        )) : [];
        ob_start(); ?>
        <section class="kc-vd-card"><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">▤</span><h3>Registration History</h3></div>
        <p class="kc-vd-note">यहाँ आपकी टीम के सभी registered members और उनका approval status दिखाई देगा।</p>
        <div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Name</th><th>Phone</th><th>Email</th><th>Registration Date</th><th>Status</th></tr></thead><tbody>
        <?php if ($rows): foreach ($rows as $row): ?><tr><td><?php echo esc_html($row->full_name); ?></td><td><?php echo esc_html($row->phone ?: '—'); ?></td><td><?php echo esc_html($row->email ?: '—'); ?></td><td><?php echo esc_html(mysql2date(get_option('date_format'), $row->created_at)); ?></td><td><span class="kc-vd-status is-<?php echo esc_attr(sanitize_html_class($row->status)); ?>"><?php echo esc_html(ucfirst($row->status)); ?></span></td></tr><?php endforeach; else: ?><tr><td colspan="5" class="kc-vd-empty">No registration history found.</td></tr><?php endif; ?>
        </tbody></table></div></section>
        <?php return ob_get_clean();
    }


    /**
     * Shared access gate for the modular Elementor dashboard widgets.
     * Administrators with the volunteer-management capability may preview them too.
     */
    private function dashboard_component_allowed() {
        return $this->require_volunteer();
    }

    public function volunteer_header_shortcode() {
        if (!$this->dashboard_component_allowed()) {
            return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        }
        $user = wp_get_current_user();
        $avatar = get_avatar(get_current_user_id(), 52, '', $user->display_name, ['class' => 'kc-vd-avatar']);
        ob_start();
        echo $this->notice_from_query();
        ?>
        <section class="kc-vd-welcome kc-vd-component kc-vd-component-header">
            <div>
                <div class="kc-vd-eyebrow">VOLUNTEER PORTAL</div>
                <h2>Volunteer Dashboard</h2>
                <p>Welcome, <?php echo esc_html($user->display_name); ?>!</p>
            </div>
            <div class="kc-vd-component-user"><?php echo $avatar; ?><span><?php echo esc_html($user->display_name); ?></span></div>
        </section>
        <?php ?><script>(function(){if(window.kcSktMenuReadyV2)return;window.kcSktMenuReadyV2=true;function closest(el,sel){return el&&el.nodeType===1&&el.closest?el.closest(sel):null;}function closeMenu(shell){if(!shell)return;shell.classList.remove('kc-skt-nav-open');var toggle=shell.querySelector('.kc-skt-menu-toggle');if(toggle){toggle.setAttribute('aria-expanded','false');toggle.setAttribute('aria-label','Open navigation menu');}}document.addEventListener('click',function(e){var btn=closest(e.target,'.kc-skt-menu-toggle');if(btn){var shell=closest(btn,'.kc-admin-portal-shell');if(!shell)return;e.preventDefault();e.stopPropagation();var open=!shell.classList.contains('kc-skt-nav-open');shell.classList.toggle('kc-skt-nav-open',open);btn.setAttribute('aria-expanded',open?'true':'false');btn.setAttribute('aria-label',open?'Close navigation menu':'Open navigation menu');return;}var link=closest(e.target,'.kc-admin-portal-shell .kc-vd-sidebar a');if(link){closeMenu(closest(link,'.kc-admin-portal-shell'));return;}document.querySelectorAll('.kc-admin-portal-shell.kc-skt-nav-open').forEach(function(shell){if(!shell.contains(e.target))closeMenu(shell);});},true);document.addEventListener('keydown',function(e){if(e.key==='Escape'){document.querySelectorAll('.kc-admin-portal-shell.kc-skt-nav-open').forEach(closeMenu);}});})();</script><?php
        return ob_get_clean();
    }

    public function volunteer_stats_shortcode() {
        if (!$this->dashboard_component_allowed()) {
            return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        }
        global $wpdb;
        $uid = get_current_user_id();
        $team = $this->get_team($uid);
        $team_id = $team ? (int) $team->id : 0;
        $members = $team_id ? (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('team_members')} WHERE team_id = %d AND status = 'active'", $team_id
        )) : 0;
        $activities = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE volunteer_user_id = %d OR submitted_by_user_id = %d", $uid, $uid
        ));
        $approved = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE (volunteer_user_id = %d OR submitted_by_user_id = %d) AND status = 'approved'", $uid, $uid
        ));
        $pending = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE (volunteer_user_id = %d OR submitted_by_user_id = %d) AND status = 'pending'", $uid, $uid
        ));
        ob_start(); ?>
        <section class="kc-vd-stats kc-vd-component" aria-label="Volunteer statistics">
            <article class="kc-vd-stat kc-vd-blue"><span class="kc-vd-stat-icon">♧</span><span class="kc-vd-stat-label">Total Members</span><strong><?php echo esc_html(number_format_i18n($members)); ?></strong></article>
            <article class="kc-vd-stat kc-vd-orange"><span class="kc-vd-stat-icon">▤</span><span class="kc-vd-stat-label">Activities Submitted</span><strong><?php echo esc_html(number_format_i18n($activities)); ?></strong></article>
            <article class="kc-vd-stat kc-vd-green"><span class="kc-vd-stat-icon">✓</span><span class="kc-vd-stat-label">Approved</span><strong><?php echo esc_html(number_format_i18n($approved)); ?></strong></article>
            <article class="kc-vd-stat kc-vd-red"><span class="kc-vd-stat-icon">◷</span><span class="kc-vd-stat-label">Pending</span><strong><?php echo esc_html(number_format_i18n($pending)); ?></strong></article>
        </section>
        <?php return ob_get_clean();
    }

    public function volunteer_profile_shortcode($wrap = true) {
        if (!$this->dashboard_component_allowed()) return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        global $wpdb;
        $uid = get_current_user_id(); $user = wp_get_current_user();
        $profile = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('volunteer_profiles')} WHERE user_id = %d LIMIT 1", $uid));
        $phone = $profile ? $profile->phone : get_user_meta($uid, 'kc_mobile_number', true);
        $code = $profile ? $profile->volunteer_code : '';
        $status = $profile ? ucfirst($profile->status) : 'Administrator';
        $joined = ($profile && !empty($profile->created_at)) ? mysql2date(get_option('date_format'), $profile->created_at) : '—';
        $photo = get_user_meta($uid, 'kc_profile_photo', true) ?: get_avatar_url($uid, ['size'=>400]);
        if (get_user_meta($uid, 'kc_profile_photo', true)) $photo = add_query_arg('kcvmv', absint(get_user_meta($uid, 'kc_profile_photo_updated', true)), $photo);
        $address = get_user_meta($uid, 'kc_location_hierarchy', true);
        if (is_array($address)) $address = implode(', ', array_filter($address));
        if (!$address) $address = get_user_meta($uid, 'kc_address', true);
        ob_start(); ?>
        <section class="kc-vd-card kc-vd-component kc-vd-profile-card">
            <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">♙</span><h3>My Profile</h3><span class="kc-vd-view-all">Account Details</span></div>
            <?php if (isset($_GET['kc_profile_updated'])): ?><div class="kc-notice">Profile updated successfully.</div><?php elseif (isset($_GET['kc_profile_error'])): ?><div class="kc-notice kc-notice-error">Profile could not be updated. Please check the details and try again.</div><?php endif; ?>
            <div class="kc-vd-profile-grid">
                <div><span>Full Name</span><strong><?php echo esc_html($user->display_name); ?></strong></div>
                <div><span>Email Address</span><strong><?php echo esc_html($user->user_email); ?></strong></div>
                <div><span>Mobile Number (Not Editable)</span><strong><?php $wa=$this->whatsapp_url($phone); if($wa): ?><a href="<?php echo esc_url($wa); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($phone); ?></a><?php else: echo esc_html($phone ?: 'Not provided'); endif; ?></strong></div>
                <div><span>Address</span><strong><?php echo esc_html($address ?: 'Not provided'); ?></strong></div>
                <div><span>Volunteer ID</span><strong><?php echo esc_html($code ?: '—'); ?></strong></div>
                <div><span>Account Status</span><strong><?php echo esc_html($status); ?></strong></div>
                <div><span>Registered</span><strong><?php echo esc_html($joined); ?></strong></div>
            </div>
            <h3 class="kc-profile-edit-title">Edit Profile</h3>
            <form class="kc-profile-edit-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="kc_update_volunteer_profile"><?php echo $this->form_nonce('kc_update_volunteer_profile'); ?>
                <label>Full Name<input type="text" name="full_name" required maxlength="190" value="<?php echo esc_attr($user->display_name); ?>"></label>
                <label>Email Address<input type="email" name="email" value="<?php echo esc_attr($user->user_email); ?>"></label>
                <label>Mobile Number<input type="text" value="<?php echo esc_attr($phone); ?>" readonly disabled><small>Mobile number cannot be changed.</small></label>
                <label>Address<input type="text" name="address" maxlength="500" value="<?php echo esc_attr($address); ?>"></label><label>Assembly Constituency<input type="text" name="assembly" value="<?php echo esc_attr(get_user_meta($uid,'kc_assembly_constituency',true)); ?>"></label><label>Tehsil<input type="text" name="tehsil" value="<?php echo esc_attr(get_user_meta($uid,'kc_tehsil',true)); ?>"></label><label>Panchayat<input type="text" name="panchayat" value="<?php echo esc_attr(get_user_meta($uid,'kc_panchayat',true)); ?>"></label><label>Village<input type="text" name="village" value="<?php echo esc_attr(get_user_meta($uid,'kc_village',true)); ?>"></label>
                <label>Profile Photo<input type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp"></label>
                <img class="kc-profile-edit-preview" src="<?php echo esc_url($photo); ?>" alt="Current profile photo">
                <button class="kc-button" type="submit">Save Profile</button>
            </form>
        </section>
        <?php $html = ob_get_clean(); return $wrap ? $this->wrap_portal_page($html, 'profile') : $html;
    }

    public function volunteer_team_shortcode() {
        if (!$this->dashboard_component_allowed()) {
            return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        }
        global $wpdb;
        $team = $this->get_team(get_current_user_id());
        $team_id = $team ? (int) $team->id : 0;
        $rows = $team_id ? $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table('team_members')} WHERE team_id = %d ORDER BY created_at DESC, id DESC LIMIT 5", $team_id
        )) : [];
        $team_url = add_query_arg('kc_section', 'team', home_url('/volunteer-dashboard/'));
        $team_voting_total=$team_id?(int)$wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(voting_members),0) FROM {$this->table('team_members')} WHERE team_id=%d",$team_id)):0;
        ob_start(); ?>
        <section class="kc-vd-card kc-vd-component">
            <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">♧</span><h3>My Team</h3><span class="kc-vd-note">Total Voting Members: <?php echo number_format_i18n($team_voting_total); ?></span>
                <a class="kc-vd-view-all" href="<?php echo esc_url($team_url); ?>">View All →</a>
            </div>
            <div class="kc-vd-table-wrap"><table class="kc-vd-table">
                <thead><tr><th>Name</th><th>Mobile</th><th>Voting Members</th><th>Registration Date</th><th>Status</th></tr></thead><tbody>
                <?php if ($rows): foreach ($rows as $member): ?>
                    <tr><td><?php echo esc_html($member->full_name); ?></td><td><?php echo esc_html($member->phone ?: '—'); ?></td><td><?php echo number_format_i18n((int)$member->voting_members); ?></td><td><?php echo esc_html(mysql2date(get_option('date_format'), $member->created_at)); ?></td><td><span class="kc-vd-status is-<?php echo esc_attr(sanitize_html_class($member->status)); ?>"><?php echo esc_html(ucfirst($member->status)); ?></span></td></tr>
                <?php endforeach; else: ?>
                    <tr><td colspan="5" class="kc-vd-empty">No team members added yet. <a href="<?php echo esc_url($team_url); ?>">Add your first member</a>.</td></tr>
                <?php endif; ?>
                </tbody></table></div>
        </section>
        <?php return ob_get_clean();
    }

    public function volunteer_recent_activity_shortcode() {
        if (!$this->dashboard_component_allowed()) {
            return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        }
        global $wpdb;
        $uid = get_current_user_id();
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table('activities')} WHERE volunteer_user_id = %d OR submitted_by_user_id = %d ORDER BY created_at DESC LIMIT 5", $uid, $uid
        ));
        $activity_url = add_query_arg('kc_section', 'activity', home_url('/volunteer-dashboard/'));
        $submit_url = add_query_arg('kc_section', 'submit_activity', home_url('/volunteer-dashboard/'));
        ob_start(); ?>
        <section class="kc-vd-card kc-vd-component">
            <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">◷</span><h3>Recent Activity</h3>
                <a class="kc-vd-view-all" href="<?php echo esc_url($activity_url); ?>">View All →</a>
            </div>
            <div class="kc-vd-activity-list">
                <?php if ($rows): foreach ($rows as $activity):
                    $state = sanitize_html_class($activity->status);
                    $status_text = ucwords(str_replace('_', ' ', $activity->status)); ?>
                    <div class="kc-vd-activity"><span class="kc-vd-activity-dot is-<?php echo esc_attr($state); ?>">•</span>
                        <div class="kc-vd-activity-text"><strong><?php echo esc_html($activity->title); ?></strong><span><?php echo esc_html($status_text); ?></span></div>
                        <time><?php echo esc_html(mysql2date(get_option('date_format') . ', ' . get_option('time_format'), $activity->created_at)); ?></time>
                    </div>
                <?php endforeach; else: ?>
                    <p class="kc-vd-empty">No activity submitted yet. <a href="<?php echo esc_url($submit_url); ?>">Submit your first activity</a>.</p>
                <?php endif; ?>
            </div>
        </section>
        <?php return ob_get_clean();
    }

    private function get_volunteer_referral_code($user_id) {
        $code = get_user_meta($user_id, 'kc_personal_referral_code', true);
        if (!$code) {
            $code = 'KC' . strtoupper(wp_generate_password(8, false, false));
            update_user_meta($user_id, 'kc_personal_referral_code', $code);
        }
        return $code;
    }

    private function get_volunteer_referral_url($user_id) {
        $code = $this->get_volunteer_referral_code($user_id);
        return add_query_arg('kc_ref', rawurlencode($code), home_url('/volunteer-registration/'));
    }

    private function referral_share_links($url) {
        $encoded = rawurlencode($url);
        $message = rawurlencode('Join our volunteer team: ' . $url);
        return '<div class="kc-vd-share kc-vd-social-share"><span>Share referral link:</span>'
            . '<a class="kc-share-whatsapp" target="_blank" rel="noopener" href="https://wa.me/?text=' . $message . '">WhatsApp</a>'
            . '<a class="kc-share-facebook" target="_blank" rel="noopener" href="https://www.facebook.com/sharer/sharer.php?u=' . $encoded . '">Facebook</a>'
            . '<a class="kc-share-x" target="_blank" rel="noopener" href="https://twitter.com/intent/tweet?text=' . $message . '">X (Twitter)</a>'
            . '<button type="button" class="kc-vd-copy" data-copy-url="' . esc_attr($url) . '">Copy for Instagram</button></div>';
    }

    public function volunteer_referral_shortcode() {
        if (!$this->dashboard_component_allowed()) {
            return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        }
        // Generate a personal referral URL for this approved Volunteer.
        $registration_url = $this->get_volunteer_referral_url(get_current_user_id());
        $team_url = add_query_arg('kc_section', 'team', home_url('/volunteer-dashboard/'));
        $submit_url = add_query_arg('kc_section', 'submit_activity', home_url('/volunteer-dashboard/'));
        ob_start(); ?>
        <section class="kc-vd-card kc-vd-link-card kc-vd-component">
            <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">↗</span><h3>Volunteer Registration Link</h3></div>
            <div class="kc-vd-link-row">
                <input type="text" readonly value="<?php echo esc_attr($registration_url); ?>" aria-label="Volunteer registration page link">
                <button type="button" class="kc-vd-copy" data-copy-url="<?php echo esc_attr($registration_url); ?>">▣ Copy Link</button>
            </div>
            <p class="kc-vd-note">Share your personal referral link. Their registrations require Admin approval.</p><?php echo $this->referral_share_links($registration_url); ?>
            <div class="kc-vd-share"><span>Quick links:</span><a href="<?php echo esc_url($team_url); ?>">My Team</a><a href="<?php echo esc_url($submit_url); ?>">Submit Activity</a></div>
        </section>
        <?php return ob_get_clean();
    }

    public function my_team_shortcode($wrap = true) {
        if (!$this->require_volunteer() && !current_user_can('manage_options')) return '<div class="kc-panel">Please log in with an approved volunteer account.</div>';
        global $wpdb; $uid=get_current_user_id(); $is_admin=current_user_can(self::CAP_ADMIN)||current_user_can('manage_options');
        $team = $is_admin ? null : $this->get_team($uid);
        ob_start(); echo $this->notice_from_query(); ?>
        <div class="kc-vd-card kc-team-page-card">
        <?php if (!$is_admin): ?><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">＋</span><h3>Member Registration</h3><button type="button" class="kc-button kc-team-form-toggle" aria-expanded="false" onclick="var card=this.closest('.kc-team-page-card');var panel=card?card.querySelector('.kc-team-registration-form'):null;if(panel){var open=panel.hasAttribute('hidden');if(open){panel.removeAttribute('hidden');}else{panel.setAttribute('hidden','hidden');}this.setAttribute('aria-expanded',open?'true':'false');this.textContent=open?'Hide Registration Form':'Member Registration Form';}">Member Registration Form</button></div><p class="kc-vd-note">Register new team members here. New accounts remain pending until approval.</p><div class="kc-team-registration-form" hidden><?php echo do_shortcode('[fluentform id="4"]'); ?></div><?php endif; ?>
        <?php if ($is_admin): $rows=$wpdb->get_results("SELECT m.*,t.team_name,u.display_name AS volunteer_name FROM {$this->table('team_members')} m LEFT JOIN {$this->table('teams')} t ON m.team_id=t.id LEFT JOIN {$wpdb->users} u ON t.volunteer_user_id=u.ID ORDER BY m.created_at DESC");
        else: $rows=$team ? $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table('team_members')} WHERE team_id=%d ORDER BY created_at DESC,id DESC",$team->id)) : []; endif; ?>
        <div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">♧</span><h3><?php echo $is_admin?'All Team Members':'All Team Members'; ?></h3></div>
        <div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Name</th><th>Phone</th><th>Email</th><th>Voting Members</th><?php if($is_admin): ?><th>Volunteer</th><?php endif; ?><th>Status</th><th>Approval</th></tr></thead><tbody>
        <?php if($rows): foreach($rows as $row): ?><tr><td><?php echo esc_html($row->full_name); ?></td><td><?php echo esc_html($row->phone?:'—'); ?></td><td><?php echo esc_html($row->email?:'—'); ?></td><td><?php echo number_format_i18n((int)$row->voting_members); ?></td><?php if($is_admin): ?><td><?php echo esc_html($row->volunteer_name?:'—'); ?></td><?php endif; ?><td><?php echo esc_html(ucfirst($row->status)); ?></td><td><?php if(in_array($row->status,['pending','rejected'],true)): ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_review_member"><input type="hidden" name="member_id" value="<?php echo esc_attr($row->id); ?>"><?php echo $this->form_nonce('kc_review_member'); ?><button class="kc-button" name="status" value="active" type="submit">Approve</button> <button class="kc-button kc-button-muted" name="status" value="rejected" type="submit">Reject</button></form><?php else: echo esc_html(ucfirst($row->status)); endif; ?></td></tr><?php endforeach; else: ?><tr><td colspan="<?php echo $is_admin?7:6; ?>" class="kc-vd-empty">No team members registered yet.</td></tr><?php endif; ?>
        </tbody></table></div><?php if(!$is_admin && !$team): ?><p>Your team is created automatically when the first member registers.</p><?php endif; ?></div>
        <?php $html=ob_get_clean(); return $wrap ? $this->wrap_portal_page($html,'team') : $html;
    }

    public function handle_review_member() {
        if (!is_user_logged_in() || !isset($_POST['_kc_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'])), 'kc_review_member')) wp_die('Security check failed.');
        global $wpdb;
        $member_id = absint($_POST['member_id'] ?? 0);
        $status = sanitize_key(wp_unslash($_POST['status'] ?? ''));
        if (!in_array($status, ['active','rejected'], true)) wp_die('Invalid decision.');
        $member = $wpdb->get_row($wpdb->prepare("SELECT m.*, t.volunteer_user_id FROM {$this->table('team_members')} m INNER JOIN {$this->table('teams')} t ON t.id=m.team_id WHERE m.id=%d", $member_id));
        if (!$member) wp_die('Member not found.');
        $is_admin = current_user_can(self::CAP_ADMIN) || current_user_can('manage_options');
        if (!$is_admin && ((int)$member->volunteer_user_id !== get_current_user_id() || !in_array('kc_volunteer',(array)wp_get_current_user()->roles,true))) wp_die('You cannot review this member.');
        $saved = $wpdb->update($this->table('team_members'), ['status'=>$status,'reviewed_by'=>get_current_user_id(),'reviewed_at'=>current_time('mysql')], ['id'=>$member_id]);
        if ($saved === false) wp_die('The member status could not be saved. Please try again.');
        $saved_status = $wpdb->get_var($wpdb->prepare("SELECT status FROM {$this->table('team_members')} WHERE id=%d", $member_id));
        if ($saved_status !== $status) wp_die('The member status could not be verified in the database. Please try again.');
        if (!empty($member->user_id)) {
            $account = new WP_User((int)$member->user_id);
            if ($status === 'active') { $account->set_role('kc_team_member'); wp_mail($account->user_email,'Team member account approved','Your team member account has been approved. You can now log in at '.home_url('/member-login/')); }
            else { $account->set_role('kc_pending_team_member'); wp_mail($account->user_email,'Team member registration update','Your team member registration was not approved. Please contact your Volunteer.'); }
        }
        $this->audit(get_current_user_id(),'team_member_reviewed','team_member',$member_id,'Status: '.$status);
        $back = wp_get_referer() ?: home_url('/admin-dashboard/');
        wp_safe_redirect(add_query_arg('kc_notice','member_added',$back)); exit;
    }

    private function can_access_thread($type, $id) {
        if (current_user_can(self::CAP_ADMIN) || current_user_can('manage_options')) return true;
        global $wpdb; $uid=get_current_user_id();
        if ($type === 'inquiry') {
            // The inquiry stores both owner IDs at submission time. Do not require a live team JOIN
            // here: a later team reassignment must not make a valid historical inquiry disappear.
            $row=$wpdb->get_row($wpdb->prepare("SELECT member_user_id,volunteer_user_id FROM {$this->table('inquiries')} WHERE id=%d",$id));
            return $row && ((int)$row->member_user_id===$uid || ((int)$row->volunteer_user_id===$uid && in_array('kc_volunteer',(array)wp_get_current_user()->roles,true)));
        }
        if ($type === 'activity') {
            $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('activities')} WHERE id=%d",$id));
            if (!$row) return false;
            if ((int)$row->submitted_by_user_id===$uid || (int)$row->volunteer_user_id===$uid) return true;
            if (in_array('kc_volunteer',(array)wp_get_current_user()->roles,true) && !empty($row->team_member_id)) {
                return (int)$wpdb->get_var($wpdb->prepare("SELECT t.volunteer_user_id FROM {$this->table('team_members')} m INNER JOIN {$this->table('teams')} t ON t.id=m.team_id WHERE m.id=%d",$row->team_member_id))===$uid;
            }
        }
        return false;
    }

    private function render_thread($type, $id) {
        if (!$this->can_access_thread($type,$id)) return '';
        global $wpdb;
        $messages=$wpdb->get_results($wpdb->prepare("SELECT m.*,u.display_name FROM {$this->table('messages')} m LEFT JOIN {$wpdb->users} u ON u.ID=m.sender_user_id WHERE m.context_type=%s AND m.context_id=%d ORDER BY m.created_at ASC",$type,$id));
        ob_start(); ?>
        <div class="kc-thread"><div class="kc-thread-messages">
        <?php if($messages): foreach($messages as $msg): ?><article class="kc-thread-message"><strong><?php echo esc_html($msg->display_name?:'User'); ?></strong><time><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'),$msg->created_at)); ?></time><p><?php echo nl2br(esc_html($msg->message)); ?></p></article><?php endforeach; else: ?><p class="kc-thread-empty">No replies yet.</p><?php endif; ?>
        </div><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_send_thread_message"><input type="hidden" name="context_type" value="<?php echo esc_attr($type); ?>"><input type="hidden" name="context_id" value="<?php echo esc_attr($id); ?>"><?php echo $this->form_nonce('kc_send_thread_message_'.$type.'_'.$id); ?><textarea name="thread_message" rows="2" required maxlength="5000" placeholder="Write a reply or follow-up..."></textarea><button type="submit" class="kc-button">Send Reply</button></form></div>
        <?php return ob_get_clean();
    }

    public function handle_thread_message() {
        if (!is_user_logged_in()) wp_die('Login required.');
        $type=sanitize_key(wp_unslash($_POST['context_type']??'')); $id=absint($_POST['context_id']??0);
        if (!in_array($type,['inquiry','activity'],true) || !$id || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce']??'')),'kc_send_thread_message_'.$type.'_'.$id) || !$this->can_access_thread($type,$id)) wp_die('You cannot access this conversation.');
        $message=sanitize_textarea_field(wp_unslash($_POST['thread_message']??''));
        if ($message!=='') { global $wpdb; $wpdb->insert($this->table('messages'),['context_type'=>$type,'context_id'=>$id,'sender_user_id'=>get_current_user_id(),'message'=>$message,'created_at'=>current_time('mysql')]); }
        $back=wp_get_referer()?:home_url('/member-dashboard/'); wp_safe_redirect(add_query_arg('kc_message_sent','1',$back)); exit;
    }

    public function conversation_inbox_shortcode() {
        if (!(current_user_can(self::CAP_ADMIN)||current_user_can('manage_options')||$this->require_volunteer())) return '';
        global $wpdb; $uid=get_current_user_id(); $admin=current_user_can(self::CAP_ADMIN)||current_user_can('manage_options');
        if ($admin) $inq=$wpdb->get_results("SELECT i.*,u.display_name FROM {$this->table('inquiries')} i LEFT JOIN {$wpdb->users} u ON u.ID=i.member_user_id ORDER BY i.created_at DESC LIMIT 100");
        else $inq=$wpdb->get_results($wpdb->prepare("SELECT DISTINCT i.*,u.display_name FROM {$this->table('inquiries')} i LEFT JOIN {$wpdb->users} u ON u.ID=i.member_user_id LEFT JOIN {$this->table('team_members')} m ON m.id=i.team_member_id LEFT JOIN {$this->table('teams')} t ON t.id=m.team_id WHERE (i.volunteer_user_id=%d OR t.volunteer_user_id=%d) ORDER BY i.created_at DESC LIMIT 100",$uid,$uid));
        ob_start(); ?><section class="kc-vd-card kc-conversation-inbox"><h2>Team Member Inquiries</h2><?php if($inq): foreach($inq as $i): ?><div class="kc-inquiry-card"><h3><?php echo esc_html($i->subject?:'Member Inquiry'); ?> <small>— <?php echo esc_html($i->display_name); ?></small></h3><p><?php echo nl2br(esc_html($i->message)); ?></p><time><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'),$i->created_at)); ?></time><?php echo $this->render_thread('inquiry',(int)$i->id); ?></div><?php endforeach; else: ?><p>No inquiries yet.</p><?php endif; ?></section><?php return ob_get_clean();
    }

    /** Resolve Fluent Forms upload values (URL, attachment ID, JSON or nested array). */
    private function extract_profile_image_url($value) {
        if (is_object($value)) $value = (array) $value;
        if (is_numeric($value) && (int)$value > 0) {
            $url = wp_get_attachment_url((int)$value);
            if ($url) return $url;
        }
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') return '';
            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_object($decoded))) return $this->extract_profile_image_url($decoded);
            $unserialized = maybe_unserialize($value);
            if ($unserialized !== $value) return $this->extract_profile_image_url($unserialized);
            if (filter_var($value, FILTER_VALIDATE_URL)) return esc_url_raw($value);
            if (preg_match('~^(?:/)?wp-content/uploads/~i', $value)) return esc_url_raw(home_url('/' . ltrim($value, '/')));
            return '';
        }
        if (is_array($value)) {
            foreach (['url','value','src','file_url','upload_url','attachment_url','attachment_id','id','file'] as $key) {
                if (isset($value[$key])) { $url = $this->extract_profile_image_url($value[$key]); if ($url) return $url; }
            }
            foreach ($value as $item) { $url = $this->extract_profile_image_url($item); if ($url) return $url; }
        }
        return '';
    }

    /** Recover a missing image from the original Form #4 entry using the member email. */
    private function recover_profile_image_from_fluentforms($member, $user_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'fluentform_submissions';
        if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) return '';
        // Match by the registered member email; Fluent Forms may record different submitter IDs across versions.
        $rows = $wpdb->get_results("SELECT response FROM {$table} WHERE form_id = 4 ORDER BY id DESC LIMIT 300");
        $email = strtolower(trim((string)($member->email ?? '')));
        if (!$email) return '';
        foreach ((array)$rows as $row) {
            $data = json_decode((string)$row->response, true);
            if (!is_array($data)) continue;
            $entry_email = strtolower(trim((string)($data['email'] ?? '')));
            if (!$entry_email || $email !== $entry_email) continue;
            $raw = $data['image-upload'] ?? ($data['profile_image'] ?? ($data['profile_photo'] ?? ($data['photo'] ?? '')));
            $url = $this->extract_profile_image_url($raw);
            if ($url) {
                $wpdb->update($this->table('team_members'), ['profile_image'=>$url], ['id'=>(int)$member->id]);
                update_user_meta($user_id, 'kc_team_member_profile_image', $url);
                return $url;
            }
        }
        return '';
    }

    private function team_member_profile_image_url($member, $user_id) {
        $candidates = [get_user_meta($user_id, 'kc_team_member_profile_image', true), $member->profile_image ?? '', get_user_meta($user_id, 'profile_image', true), get_user_meta($user_id, 'image-upload', true), get_user_meta($user_id, 'kc_profile_image', true)];
        foreach ($candidates as $candidate) { $url = $this->extract_profile_image_url($candidate); if ($url) { $version = absint(get_user_meta($user_id, 'kc_team_member_profile_image_updated', true)); return $version ? add_query_arg('kcvmv', $version, $url) : $url; } }
        $recovered = $this->recover_profile_image_from_fluentforms($member, $user_id);
        if ($recovered) return $recovered;
        return get_avatar_url($user_id, ['size'=>400]);
    }

    public function team_member_dashboard_shortcode() {
        if (!is_user_logged_in()) return '<div class="kc-panel">Please log in to access your member dashboard.</div>';
        $user = wp_get_current_user();
        if (!in_array('kc_team_member', (array) $user->roles, true)) return '<div class="kc-panel">Your member account is not approved yet.</div>';
        global $wpdb;
        $uid = get_current_user_id();
        $member = $wpdb->get_row($wpdb->prepare(
            "SELECT m.*, t.volunteer_user_id FROM {$this->table('team_members')} m LEFT JOIN {$this->table('teams')} t ON t.id = m.team_id WHERE m.user_id = %d AND m.status IN ('active','approved') ORDER BY m.id DESC LIMIT 1", $uid
        ));
        if (!$member) return '<div class="kc-panel">Member profile not found. Please contact your Volunteer.</div>';

        $member_id = (int) $member->id;
        $activities = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE submitted_by_user_id = %d OR team_member_id = %d", $uid, $member_id
        ));
        $approved = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE (submitted_by_user_id = %d OR team_member_id = %d) AND status = 'approved'", $uid, $member_id
        ));
        $pending = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('activities')} WHERE (submitted_by_user_id = %d OR team_member_id = %d) AND status = 'pending'", $uid, $member_id
        ));
        $inquiries = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table('inquiries')} WHERE member_user_id = %d OR team_member_id = %d ORDER BY created_at DESC LIMIT 50", $uid, $member_id
        ));
        $recent = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$this->table('activities')} WHERE submitted_by_user_id = %d OR team_member_id = %d ORDER BY created_at DESC LIMIT 5", $uid, $member_id
        ));
        $photo = $this->team_member_profile_image_url($member, $uid);
        $address = get_user_meta($uid, 'kc_team_member_address', true);
        $logout = wp_logout_url(home_url('/account-login/'));
        $dashboard_url = home_url('/member-dashboard/');
        $section_url = function($key) use ($dashboard_url) { return add_query_arg('kc_member_section', $key, $dashboard_url); };
        $section = isset($_GET['kc_member_section']) ? sanitize_key(wp_unslash($_GET['kc_member_section'])) : 'dashboard';
        $allowed = ['dashboard', 'profile', 'activity', 'submit_activity', 'inquiries', 'reposting'];
        if (!in_array($section, $allowed, true)) $section = 'dashboard';
        $avatar = '<img class="kc-vd-avatar" src="' . esc_url($photo) . '" alt="' . esc_attr($member->full_name) . '">';
        $brand = get_custom_logo();
        if (!$brand) $brand = '<a href="' . esc_url(home_url('/')) . '"><span class="kc-vd-brand-name">' . esc_html(get_bloginfo('name')) . '</span></a>';

        ob_start();
        echo $this->notice_from_query();
        ?>
        <div class="kc-vd-shell kc-team-member-dashboard kc-admin-portal-shell kc-member-modern-shell">
            <header class="kc-vd-topbar">
                
                <div class="kc-vd-brand"><?php echo wp_kses_post($brand); ?><span class="kc-vd-brand-fallback">Team Member Portal</span></div>
                <div class="kc-vd-user"><?php echo $avatar; ?><div class="kc-vd-user-meta"><span><?php echo esc_html($member->full_name); ?></span></div></div>
            </header>
            <div class="kc-vd-layout">
                <aside class="kc-vd-sidebar" aria-label="Team member dashboard navigation">
                    <a class="<?php echo $section === 'dashboard' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('dashboard')); ?>"><span>▦</span>Dashboard</a>
                    <a class="<?php echo $section === 'profile' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('profile')); ?>"><span>♙</span>My Profile</a>
                    <a class="<?php echo $section === 'activity' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('activity')); ?>"><span>◷</span>My Activities</a>
                    <a class="<?php echo $section === 'submit_activity' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('submit_activity')); ?>"><span>＋</span>Submit Activity</a>
                    <a class="<?php echo $section === 'inquiries' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('inquiries')); ?>"><span>✉</span>My Inquiries</a>
                    <a class="<?php echo $section === 'reposting' ? 'is-active' : ''; ?>" href="<?php echo esc_url($section_url('reposting')); ?>"><span>↗</span>Explore Reposting</a>
                    <a href="<?php echo esc_url($logout); ?>"><span>⇥</span>Logout</a>
                </aside>
                <nav class="kc-skt-mobile-nav" aria-label="Team Member dashboard navigation">
                    <?php $member_mobile = ['dashboard'=>['⌂','Dashboard'],'profile'=>['♙','My Profile'],'activity'=>['◷','My Activities'],'submit_activity'=>['＋','Submit Activity'],'inquiries'=>['✉','My Inquiries']]; foreach ($member_mobile as $mobile_key=>$mobile_data): ?>
                    <a class="<?php echo $section===$mobile_key?'is-active':''; ?>" href="<?php echo esc_url($section_url($mobile_key)); ?>" aria-label="<?php echo esc_attr($mobile_data[1]); ?>" title="<?php echo esc_attr($mobile_data[1]); ?>"><span aria-hidden="true"><?php echo esc_html($mobile_data[0]); ?></span></a>
                    <?php endforeach; ?>
                    <a class="kc-mobile-logout" href="<?php echo esc_url($logout); ?>" aria-label="Logout" title="Logout"><span aria-hidden="true">⇥</span></a>
                </nav>
                <main class="kc-vd-main">
                    <?php if ($section === 'profile'): ?>
                        <?php if (isset($_GET['kc_profile_updated'])): ?><div class="kc-notice">Profile updated successfully.</div><?php elseif (isset($_GET['kc_profile_error'])): ?><div class="kc-notice kc-notice-error">Profile could not be updated. Please check the details and try again.</div><?php endif; ?>
                        <section class="kc-vd-card kc-member-edit-profile"><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">♙</span><h3>My Profile</h3></div><form class="kc-profile-edit-form" method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_update_team_member_profile"><?php echo $this->form_nonce('kc_update_team_member_profile'); ?>
                            <label>Full Name<input type="text" name="full_name" required maxlength="190" value="<?php echo esc_attr($member->full_name); ?>"></label>
                            <label>Email Address<input type="email" name="email" value="<?php echo esc_attr($member->email ?: $user->user_email); ?>"></label>
                            <label>Father's Name<input type="text" name="father_name" maxlength="190" value="<?php echo esc_attr($member->father_name); ?>"></label>
                            <label>Gender<input type="text" name="gender" maxlength="30" value="<?php echo esc_attr($member->gender); ?>"></label>
                            <label>Address<input type="text" name="address" maxlength="500" value="<?php echo esc_attr($address); ?>"></label><label>Assembly Constituency<input type="text" name="assembly" value="<?php echo esc_attr(get_user_meta($uid,'kc_assembly_constituency',true)); ?>"></label><label>Tehsil<input type="text" name="tehsil" value="<?php echo esc_attr(get_user_meta($uid,'kc_tehsil',true)); ?>"></label><label>Panchayat<input type="text" name="panchayat" value="<?php echo esc_attr(get_user_meta($uid,'kc_panchayat',true)); ?>"></label><label>Village<input type="text" name="village" value="<?php echo esc_attr(get_user_meta($uid,'kc_village',true)); ?>"></label>
                            <label>Voting Members<input type="number" min="0" name="voting_members" value="<?php echo esc_attr((int) $member->voting_members); ?>"></label>
                            <label>Family Members / Details<textarea name="family_members" rows="3"><?php echo esc_textarea(is_string($member->family_members) ? $member->family_members : wp_json_encode($member->family_members)); ?></textarea></label>
                            <label>Mobile Number<input type="text" value="<?php echo esc_attr($member->phone); ?>" readonly disabled><small>Mobile number cannot be changed.</small></label>
                            <label>Profile Photo<input type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp"></label>
                            <img class="kc-profile-edit-preview" src="<?php echo esc_url($photo); ?>" alt="Current profile photo"><button class="kc-button" type="submit">Save Profile</button>
                        </form></section>
                    <?php elseif ($section === 'activity'): ?>
                        <?php echo $this->my_activities_shortcode(false); ?>
                    <?php elseif ($section === 'submit_activity'): ?>
                        <?php echo $this->activity_submission_shortcode(false); ?>
                    <?php elseif ($section === 'reposting'): ?>
                        <?php echo $this->reposting_shortcode(false); ?>
                    <?php elseif ($section === 'inquiries'): ?>
                        <?php if (isset($_GET['kc_inquiry_sent'])): ?><div class="kc-notice">Your inquiry has been submitted successfully.</div><?php elseif (isset($_GET['kc_inquiry_error'])): ?><div class="kc-notice kc-notice-error">Your inquiry could not be saved. Please try again.</div><?php endif; ?>
                        <section class="kc-vd-card"><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">✉</span><h3>Send an Inquiry</h3></div><form class="kc-vd-inquiry-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_send_inquiry"><?php echo $this->form_nonce('kc_send_inquiry'); ?><label>Subject<input type="text" name="inquiry_subject" maxlength="190" placeholder="Subject (optional)"></label><label>Message<textarea name="inquiry_message" rows="4" required maxlength="5000" placeholder="Write your question or inquiry..."></textarea></label><button class="kc-button" type="submit">Submit Inquiry</button></form></section>
                        <section class="kc-vd-card"><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">▤</span><h3>Inquiry History</h3></div><?php if ($inquiries): foreach ($inquiries as $q): ?><div class="kc-inquiry-card"><h3><?php echo esc_html($q->subject ?: 'Inquiry'); ?></h3><p><?php echo nl2br(esc_html($q->message)); ?></p><time><?php echo esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $q->created_at)); ?></time><?php echo $this->render_thread('inquiry', (int) $q->id); ?></div><?php endforeach; else: ?><p>Your inquiries and replies will appear here.</p><?php endif; ?></section>
                    <?php else: ?>
                        <section class="kc-vd-welcome"><div><div class="kc-vd-eyebrow">TEAM MEMBER PORTAL</div><h2>Team Member Dashboard</h2><p>Welcome, <?php echo esc_html($member->full_name); ?>!</p></div></section>
                        <section class="kc-vd-card kc-volunteer-rank-card"><div class="kc-volunteer-rank-profile"><img src="<?php echo esc_url($photo); ?>" alt="Team member profile"></div><div class="kc-volunteer-rank-info"><span class="kc-vd-note">YOUR PROFILE</span><h3><?php echo esc_html($member->full_name); ?></h3><p><?php echo esc_html($address ?: 'Address not provided'); ?></p><small>Voting Members: <?php echo number_format_i18n((int)$member->voting_members); ?></small><small>Mobile: <?php $wa=$this->whatsapp_url($member->phone); if($wa): ?><a href="<?php echo esc_url($wa); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($member->phone); ?></a><?php else: echo esc_html($member->phone ?: '—'); endif; ?></small><p><a class="kc-button" href="<?php echo esc_url($section_url('profile')); ?>">Edit Profile</a></p></div></section>
                        <section class="kc-vd-stats" aria-label="Team member statistics">
                            <article class="kc-vd-stat kc-vd-orange"><span class="kc-vd-stat-icon">▤</span><span class="kc-vd-stat-label">Activities Submitted</span><strong><?php echo esc_html(number_format_i18n($activities)); ?></strong></article>
                            <article class="kc-vd-stat kc-vd-green"><span class="kc-vd-stat-icon">✓</span><span class="kc-vd-stat-label">Approved Activities</span><strong><?php echo esc_html(number_format_i18n($approved)); ?></strong></article>
                            <article class="kc-vd-stat kc-vd-red"><span class="kc-vd-stat-icon">◷</span><span class="kc-vd-stat-label">Pending Activities</span><strong><?php echo esc_html(number_format_i18n($pending)); ?></strong></article>
                            <article class="kc-vd-stat kc-vd-blue"><span class="kc-vd-stat-icon">✉</span><span class="kc-vd-stat-label">Total Inquiries</span><strong><?php echo esc_html(number_format_i18n(count($inquiries))); ?></strong></article>
                        </section>
                        <section class="kc-vd-card"><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">◷</span><h3>Recent Activities</h3><a class="kc-vd-view-all" href="<?php echo esc_url($section_url('activity')); ?>">See all →</a></div><?php if ($recent): foreach ($recent as $activity): ?><div class="kc-vd-activity"><span class="kc-vd-activity-dot"></span><div><strong><?php echo esc_html($activity->title); ?></strong><p><?php echo esc_html($activity->category ?: 'Activity'); ?> · <?php echo esc_html(mysql2date(get_option('date_format'), $activity->activity_date)); ?></p></div><span class="kc-status is-<?php echo esc_attr(sanitize_html_class($activity->status)); ?>"><?php echo esc_html(ucwords(str_replace('_', ' ', $activity->status))); ?></span></div><?php endforeach; else: ?><p>No activities submitted yet. Start by submitting your first activity.</p><?php endif; ?><p><a class="kc-button" href="<?php echo esc_url($section_url('submit_activity')); ?>">＋ Submit Activity</a></p></section>
                        <section class="kc-vd-card"><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">✉</span><h3>Recent Inquiries</h3><a class="kc-vd-view-all" href="<?php echo esc_url($section_url('inquiries')); ?>">See all →</a></div><?php if ($inquiries): foreach (array_slice($inquiries, 0, 3) as $q): ?><div class="kc-inquiry-card"><h3><?php echo esc_html($q->subject ?: 'Inquiry'); ?></h3><p><?php echo esc_html(wp_trim_words($q->message, 22)); ?></p><time><?php echo esc_html(mysql2date(get_option('date_format'), $q->created_at)); ?></time></div><?php endforeach; else: ?><p>You have not submitted any inquiries yet.</p><?php endif; ?></section>
                    <?php endif; ?>
                </main>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    private function kc_profile_upload_url($field) {
        if (empty($_FILES[$field]) || !is_array($_FILES[$field]) || empty($_FILES[$field]['name'])) return '';
        if (!function_exists('wp_handle_upload')) require_once ABSPATH . 'wp-admin/includes/file.php';
        $file = $_FILES[$field];
        if (!empty($file['error']) && (int) $file['error'] !== UPLOAD_ERR_NO_FILE) {
            error_log('KC Volunteer Management profile image upload error: ' . absint($file['error']));
            return new WP_Error('upload_error', 'Photo upload failed. Please try again.');
        }
        if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('invalid_upload', 'The selected photo could not be received by the server.');
        }
        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) return new WP_Error('image_too_large', 'Image must be 5 MB or smaller.');
        $allowed = ['jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'];
        $detected = wp_check_filetype_and_ext($file['tmp_name'], $file['name']);
        $extension = strtolower((string) ($detected['ext'] ?? ''));
        $mime = (string) ($detected['type'] ?? '');
        // Some hosting stacks return an empty WordPress MIME result for valid WEBP/JPEG files.
        if (!$extension || !$mime) {
            $fallback = wp_check_filetype($file['name']);
            $extension = strtolower((string) ($fallback['ext'] ?? ''));
            $mime = (string) ($fallback['type'] ?? '');
        }
        if (!isset($allowed[$extension]) || $allowed[$extension] !== $mime) return new WP_Error('invalid_image', 'Please upload a valid JPG, PNG or WEBP image.');
        $image_info = @getimagesize($file['tmp_name']);
        if (!$image_info || empty($image_info['mime']) || $image_info['mime'] !== $mime) return new WP_Error('invalid_image_content', 'The uploaded file is not a valid image.');
        $uploaded = wp_handle_upload($file, ['test_form'=>false, 'mimes'=>['jpg|jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp']]);
        if (!empty($uploaded['error']) || empty($uploaded['url'])) {
            $message = !empty($uploaded['error']) ? $uploaded['error'] : 'The image could not be saved.';
            error_log('KC Volunteer Management profile image save failed: ' . sanitize_text_field($message));
            return new WP_Error('upload_error', $message);
        }
        return esc_url_raw($uploaded['url']);
    }

    private function kc_profile_post_value($key, $default='') { return sanitize_text_field(wp_unslash($_POST[$key] ?? $default)); }

    public function handle_update_volunteer_profile() {
        if (!is_user_logged_in() || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'] ?? '')), 'kc_update_volunteer_profile')) wp_die('Security check failed. Please reload your profile page and try again.');
        $uid = get_current_user_id();
        $user = wp_get_current_user();
        if (!in_array('kc_volunteer', (array) $user->roles, true) || !$this->dashboard_component_allowed()) wp_die('You are not allowed to update this profile.');

        $back = wp_get_referer() ?: home_url('/volunteer-dashboard/');
        $name = $this->kc_profile_post_value('full_name');
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $address = $this->kc_profile_post_value('address');
        $loc_parts = array_values(array_filter([$this->kc_profile_post_value('assembly'), $this->kc_profile_post_value('tehsil'), $this->kc_profile_post_value('panchayat'), $this->kc_profile_post_value('village')], static function($v) { return $v !== ''; }));
        if ($name === '' || ($email && (!is_email($email) || (email_exists($email) && strtolower($email) !== strtolower($user->user_email))))) {
            wp_safe_redirect(add_query_arg('kc_profile_error', '1', $back)); exit;
        }
        $photo = $this->kc_profile_upload_url('profile_photo');
        if (is_wp_error($photo)) {
            error_log('KC Volunteer Management volunteer profile image error for user ' . absint($uid) . ': ' . $photo->get_error_message());
            wp_safe_redirect(add_query_arg('kc_profile_error', '1', $back)); exit;
        }

        $user_data = ['ID'=>$uid, 'display_name'=>$name, 'first_name'=>$name];
        if ($email) $user_data['user_email'] = $email;
        $user_result = wp_update_user($user_data);
        if (is_wp_error($user_result)) {
            error_log('KC Volunteer Management volunteer profile update failed for user ' . absint($uid) . ': ' . $user_result->get_error_message());
            wp_safe_redirect(add_query_arg('kc_profile_error', '1', $back)); exit;
        }

        update_user_meta($uid, 'kc_address', $address);
        update_user_meta($uid, 'kc_location_hierarchy', $loc_parts);
        update_user_meta($uid, 'kc_assembly_constituency', $loc_parts[0] ?? '');
        update_user_meta($uid, 'kc_tehsil', $loc_parts[1] ?? '');
        update_user_meta($uid, 'kc_panchayat', $loc_parts[2] ?? '');
        update_user_meta($uid, 'kc_village', $loc_parts[3] ?? '');
        if ($photo) { update_user_meta($uid, 'kc_profile_photo', $photo); update_user_meta($uid, 'kc_profile_photo_updated', time()); }

        $location_ids = $this->save_location_hierarchy($loc_parts);
        global $wpdb;
        $profile_update = $wpdb->update($this->table('volunteer_profiles'), [
            'tehsil_id'=>$location_ids['tehsil_id'], 'panchayat_id'=>$location_ids['panchayat_id'],
            'village_id'=>$location_ids['village_id'], 'location_id'=>$location_ids['location_id']
        ], ['user_id'=>$uid]);
        if ($profile_update === false) {
            error_log('KC Volunteer Management volunteer location update failed for user ' . absint($uid) . ': ' . sanitize_text_field($wpdb->last_error));
            wp_safe_redirect(add_query_arg('kc_profile_error', '1', $back)); exit;
        }
        wp_safe_redirect(add_query_arg('kc_profile_updated', '1', $back)); exit;
    }

    public function handle_update_team_member_profile() {
        if (!is_user_logged_in() || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'] ?? '')), 'kc_update_team_member_profile')) wp_die('Security check failed. Please reload your profile page and try again.');
        global $wpdb;
        $uid = get_current_user_id();
        $user = wp_get_current_user();
        if (!in_array('kc_team_member', (array) $user->roles, true)) wp_die('You are not allowed to update this profile.');
        $member = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('team_members')} WHERE user_id=%d AND status IN ('active','approved') ORDER BY id DESC LIMIT 1", $uid));
        if (!$member) wp_die('Active member profile not found. Please contact your Volunteer.');

        $back = wp_get_referer() ?: home_url('/member-dashboard/');
        $name = $this->kc_profile_post_value('full_name');
        $email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
        $father = $this->kc_profile_post_value('father_name');
        $gender = $this->kc_profile_post_value('gender');
        $address = $this->kc_profile_post_value('address');
        $loc_parts = array_values(array_filter([$this->kc_profile_post_value('assembly'), $this->kc_profile_post_value('tehsil'), $this->kc_profile_post_value('panchayat'), $this->kc_profile_post_value('village')], static function($v) { return $v !== ''; }));
        $voting = max(0, absint($_POST['voting_members'] ?? 0));
        $family = sanitize_textarea_field(wp_unslash($_POST['family_members'] ?? ($member->family_members ?? '')));
        if ($name === '' || ($email && (!is_email($email) || (email_exists($email) && strtolower($email) !== strtolower($user->user_email))))) {
            wp_safe_redirect(add_query_arg('kc_profile_error', '1', $back)); exit;
        }
        $photo = $this->kc_profile_upload_url('profile_photo');
        if (is_wp_error($photo)) {
            error_log('KC Volunteer Management team member profile image error for user ' . absint($uid) . ': ' . $photo->get_error_message());
            wp_safe_redirect(add_query_arg('kc_profile_error', '1', $back)); exit;
        }

        $location_ids = $this->save_location_hierarchy($loc_parts);
        $data = [
            'full_name'=>$name, 'email'=>$email ?: $member->email, 'father_name'=>$father, 'gender'=>$gender,
            'voting_members'=>$voting, 'family_members'=>$family,
            'tehsil_id'=>$location_ids['tehsil_id'], 'panchayat_id'=>$location_ids['panchayat_id'],
            'village_id'=>$location_ids['village_id'], 'location_id'=>$location_ids['location_id']
        ];
        if ($photo) $data['profile_image'] = $photo;
        $updated = $wpdb->update($this->table('team_members'), $data, ['id'=>(int)$member->id, 'user_id'=>$uid]);
        if ($updated === false) {
            error_log('KC Volunteer Management team member DB profile update failed for user ' . absint($uid) . ': ' . sanitize_text_field($wpdb->last_error));
            wp_safe_redirect(add_query_arg('kc_profile_error', '1', $back)); exit;
        }

        $user_data = ['ID'=>$uid, 'display_name'=>$name, 'first_name'=>$name];
        if ($email) $user_data['user_email'] = $email;
        $user_result = wp_update_user($user_data);
        if (is_wp_error($user_result)) {
            error_log('KC Volunteer Management team member WP profile update failed for user ' . absint($uid) . ': ' . $user_result->get_error_message());
            wp_safe_redirect(add_query_arg('kc_profile_error', '1', $back)); exit;
        }
        update_user_meta($uid, 'kc_team_member_address', $address);
        update_user_meta($uid, 'kc_location_hierarchy', $loc_parts);
        update_user_meta($uid, 'kc_assembly_constituency', $loc_parts[0] ?? '');
        update_user_meta($uid, 'kc_tehsil', $loc_parts[1] ?? '');
        update_user_meta($uid, 'kc_panchayat', $loc_parts[2] ?? '');
        update_user_meta($uid, 'kc_village', $loc_parts[3] ?? '');
        if ($photo) {
            update_user_meta($uid, 'kc_team_member_profile_image', $photo);
            update_user_meta($uid, 'profile_image', $photo);
            update_user_meta($uid, 'kc_team_member_profile_image_updated', time());
        }
        wp_safe_redirect(add_query_arg('kc_profile_updated', '1', $back)); exit;
    }

    public function handle_inquiry_submission() {
        if (!is_user_logged_in() || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_kc_nonce'] ?? '')), 'kc_send_inquiry')) wp_die('Security check failed. Please reload the page and try again.');
        $uid = get_current_user_id();
        $user = wp_get_current_user();
        if (!in_array('kc_team_member', (array) $user->roles, true)) wp_die('Only Team Members can submit an inquiry.');
        global $wpdb;
        $member = $wpdb->get_row($wpdb->prepare(
            "SELECT m.*,t.volunteer_user_id FROM {$this->table('team_members')} m LEFT JOIN {$this->table('teams')} t ON t.id=m.team_id WHERE m.user_id=%d AND m.status IN ('active','approved') ORDER BY m.id DESC LIMIT 1",
            $uid
        ));
        $message = sanitize_textarea_field(wp_unslash($_POST['inquiry_message'] ?? ''));
        $back = wp_get_referer() ?: home_url('/member-dashboard/');
        if (!$member || $message === '') {
            wp_safe_redirect(add_query_arg('kc_inquiry_error', '1', $back)); exit;
        }
        $volunteer_owner = absint($member->volunteer_user_id ?? 0);
        if (!$volunteer_owner) {
            error_log('KC Volunteer Management inquiry rejected: no linked volunteer. Member user ID=' . absint($uid));
            wp_safe_redirect(add_query_arg('kc_inquiry_error', '1', $back)); exit;
        }
        $inserted = $wpdb->insert($this->table('inquiries'), [
            'team_member_id'=>(int)$member->id,
            'member_user_id'=>$uid,
            'volunteer_user_id'=>$volunteer_owner,
            'subject'=>sanitize_text_field(wp_unslash($_POST['inquiry_subject'] ?? '')),
            'message'=>$message,
            'created_at'=>current_time('mysql')
        ]);
        $inquiry_id = $inserted !== false ? (int)$wpdb->insert_id : 0;
        $persisted = $inquiry_id ? $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$this->table('inquiries')} WHERE id=%d AND member_user_id=%d AND volunteer_user_id=%d",
            $inquiry_id, $uid, $volunteer_owner
        )) : 0;
        if ($inserted === false || !$inquiry_id || !$persisted) {
            error_log('KC Volunteer Management inquiry save failed for member ' . absint($uid) . '; DB error=' . sanitize_text_field($wpdb->last_error));
            wp_safe_redirect(add_query_arg('kc_inquiry_error', '1', $back)); exit;
        }
        $this->audit($uid, 'inquiry_submitted', 'inquiry', $inquiry_id, 'Team member inquiry submitted');
        $volunteer_user = get_userdata($volunteer_owner); if ($volunteer_user && !empty($volunteer_user->user_email)) wp_mail($volunteer_user->user_email, 'Team member inquiry awaiting approval', $user->display_name . ' submitted an inquiry for your approval. Please review it in your Volunteer Dashboard → Team Approvals.');
        wp_safe_redirect(add_query_arg('kc_inquiry_sent', '1', $back)); exit;
    }

    public function activity_submission_shortcode($wrap_portal = true) {
        $user = wp_get_current_user();
        $is_member = is_user_logged_in() && in_array('kc_team_member', (array)$user->roles, true);
        if (!$this->require_volunteer() && !$is_member) return '<div class="kc-panel">Please log in with an approved Volunteer or Team Member account.</div>';
        $view = isset($_GET['kc_activity_view']) ? sanitize_key(wp_unslash($_GET['kc_activity_view'])) : 'submit';
        ob_start(); echo $this->notice_from_query(); ?>
        <div class="kc-panel"><h2>Submit Team Activity</h2>
        <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="kc_submit_activity"><?php echo $this->form_nonce('kc_submit_activity'); ?>
            <label>Activity title <input required name="title"></label>
            <label>Category <select name="category"><option>Door-to-door outreach</option><option>Community meeting</option><option>Public awareness</option><option>Public service</option><option>Volunteer meeting</option><option>Other</option></select></label>
            <label>Activity date <input required type="date" name="activity_date" max="<?php echo esc_attr(current_time('Y-m-d')); ?>"></label>
            <label>Visibility <select name="visibility"><option value="team">Team Only</option><option value="public">Request Public Visibility (Admin approval required)</option></select></label>
            <label>People reached <input type="number" min="0" name="people_reached" value="0"></label>
            <label>Description <textarea required name="description" rows="5"></textarea></label>
            <label>Upload Photos / Videos <input type="file" name="evidence[]" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" multiple></label><p class="kc-help">Upload up to 5 photos/videos (maximum 20 MB each).</p>
            <button type="submit">Submit for Volunteer Approval</button>
        </form></div><?php $output = ob_get_clean(); return $wrap_portal ? $this->wrap_portal_page($output, 'dashboard') : $output;
    }

    public function my_activities_shortcode($wrap_portal = true) {
        $user = wp_get_current_user();
        $is_member = is_user_logged_in() && in_array('kc_team_member', (array)$user->roles, true);
        if (!$this->require_volunteer() && !$is_member) return '<div class="kc-panel">Please log in with an approved account.</div>';
        global $wpdb;
        if ($is_member) {
            $member_id = (int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->table('team_members')} WHERE user_id=%d ORDER BY id DESC LIMIT 1", get_current_user_id()));
            $rows = $wpdb->get_results($wpdb->prepare("SELECT a.*,u.display_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} u ON u.ID=a.submitted_by_user_id WHERE (a.submitted_by_user_id=%d OR a.team_member_id=%d) ORDER BY a.created_at DESC LIMIT 100", get_current_user_id(), $member_id));
        } else {
            $rows = $wpdb->get_results($wpdb->prepare("SELECT a.*,u.display_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} u ON u.ID=a.submitted_by_user_id WHERE (a.volunteer_user_id=%d OR a.submitted_by_user_id=%d) ORDER BY a.created_at DESC LIMIT 100", get_current_user_id(), get_current_user_id()));
        }
        ob_start(); ?>
        <div class="kc-activity-feed-wrap kc-my-activities-page">
          <section class="kc-vd-card kc-feed-intro"><div><span class="kc-vd-eyebrow">YOUR CONTRIBUTIONS</span><h2>My Activities</h2><p>Track your submissions, review status and community interaction in one place.</p></div></section>
          <div class="kc-my-activities-actions"><a class="kc-button" href="<?php echo esc_url($is_member ? add_query_arg('kc_member_section','submit_activity',home_url('/member-dashboard/')) : add_query_arg('kc_section','submit_activity',home_url('/volunteer-dashboard/'))); ?>">＋ Submit Activity</a><a class="kc-button kc-button-light" href="<?php echo esc_url($is_member ? add_query_arg('kc_member_section','reposting',home_url('/member-dashboard/')) : home_url('/reposting/')); ?>">Explore Reposting</a></div>
          <section class="kc-feed-list" aria-label="My Activities">
          <?php if ($rows): foreach ($rows as $activity): $author_id=(int)$activity->submitted_by_user_id; $author_name=$activity->display_name?:'SKT Vikas Member'; $avatar=get_avatar_url($author_id?:get_current_user_id(),['size'=>96]); ?>
            <article class="kc-feed-post kc-my-activity-card">
              <header class="kc-feed-post-head"><img src="<?php echo esc_url($avatar); ?>" alt="" loading="lazy"><div class="kc-feed-author"><strong><?php echo esc_html($author_name); ?></strong><time><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'),$activity->created_at)); ?></time></div><span class="kc-status kc-feed-status is-<?php echo esc_attr(sanitize_html_class($activity->status)); ?>"><?php echo esc_html(ucwords(str_replace('_',' ',$activity->status))); ?></span></header>
              <div class="kc-feed-post-body"><h3><?php echo esc_html($activity->title); ?></h3><p><?php echo nl2br(esc_html($activity->description)); ?></p><div class="kc-feed-meta"><span><?php echo esc_html($activity->category?:'Activity'); ?></span><span><?php echo esc_html(mysql2date(get_option('date_format'),$activity->activity_date)); ?></span><span><?php echo esc_html(number_format_i18n((int)$activity->people_reached)); ?> people reached</span><span><?php echo esc_html('Visibility: '.ucfirst($activity->visibility??'team')); ?></span></div><?php if (!empty($activity->admin_comment)): ?><p class="kc-my-activity-review"><strong>Review note:</strong> <?php echo esc_html($activity->admin_comment); ?></p><?php endif; ?><?php echo $this->activity_media_links((int)$activity->id); ?></div>
              <?php echo $this->render_social_actions($activity); ?>
            </article>
          <?php endforeach; else: ?><div class="kc-vd-card kc-vd-empty"><h3>No activities submitted yet.</h3><p>Your submitted activities will appear here with their review status and discussion.</p><a class="kc-button" href="<?php echo esc_url($is_member ? add_query_arg('kc_member_section','submit_activity',home_url('/member-dashboard/')) : add_query_arg('kc_section','submit_activity',home_url('/volunteer-dashboard/'))); ?>">Submit your first activity</a></div><?php endif; ?>
          </section>
        </div>
        <?php $output = ob_get_clean(); return $wrap_portal ? $this->wrap_portal_page($output, 'history') : $output;
    }


    private function can_view_activity($activity) {
        if (!$activity) return false;
        if ((string)$activity->status === 'approved' && (string)($activity->visibility ?? 'team') === 'public') return true;
        if (!is_user_logged_in()) return false;
        $uid = get_current_user_id(); $user = wp_get_current_user();
        if (current_user_can(self::CAP_ADMIN) || current_user_can('manage_options')) return true;
        if ((int)$activity->submitted_by_user_id === $uid || (int)$activity->volunteer_user_id === $uid) return true;
        if (in_array('kc_volunteer', (array)$user->roles, true) && !empty($activity->team_member_id)) {
            global $wpdb;
            return (int)$wpdb->get_var($wpdb->prepare("SELECT t.volunteer_user_id FROM {$this->table('team_members')} m INNER JOIN {$this->table('teams')} t ON t.id=m.team_id WHERE m.id=%d", (int)$activity->team_member_id)) === $uid;
        }
        if (in_array('kc_team_member', (array)$user->roles, true)) {
            global $wpdb;
            $owner=(int)$wpdb->get_var($wpdb->prepare("SELECT t.volunteer_user_id FROM {$this->table('team_members')} m INNER JOIN {$this->table('teams')} t ON t.id=m.team_id WHERE m.user_id=%d AND m.status IN ('active','approved') ORDER BY m.id DESC LIMIT 1",$uid));
            return $owner && $owner === (int)$activity->volunteer_user_id;
        }
        return false;
    }

    public function handle_activity_like() {
        if (!is_user_logged_in()) wp_die('Login required.');
        $id=absint($_POST['activity_id']??0); $nonce=sanitize_text_field(wp_unslash($_POST['_kc_nonce']??''));
        if (!$id || !wp_verify_nonce($nonce,'kc_activity_like_'.$id)) wp_die('Security check failed.');
        global $wpdb; $activity=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('activities')} WHERE id=%d",$id));
        if (!$this->can_view_activity($activity)) wp_die('You cannot like this activity.');
        $table=$this->table('activity_likes'); $uid=get_current_user_id();
        $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE activity_id=%d AND user_id=%d",$id,$uid));
        if ($exists) $wpdb->delete($table,['activity_id'=>$id,'user_id'=>$uid],['%d','%d']);
        else $wpdb->insert($table,['activity_id'=>$id,'user_id'=>$uid,'created_at'=>current_time('mysql')],['%d','%d','%s']);
        wp_safe_redirect(wp_get_referer()?:home_url('/')); exit;
    }

    public function handle_activity_comment() {
        if (!is_user_logged_in()) wp_die('Login required.');
        $id=absint($_POST['activity_id']??0); $parent=absint($_POST['parent_id']??0); $nonce=sanitize_text_field(wp_unslash($_POST['_kc_nonce']??''));
        if (!$id || !wp_verify_nonce($nonce,'kc_activity_comment_'.$id)) wp_die('Security check failed.');
        global $wpdb; $activity=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('activities')} WHERE id=%d",$id));
        if (!$this->can_view_activity($activity)) wp_die('You cannot comment on this activity.');
        $comment=sanitize_textarea_field(wp_unslash($_POST['comment']??''));
        if ($comment!=='') {
            if ($parent) { $valid=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->table('activity_comments')} WHERE id=%d AND activity_id=%d",$parent,$id)); if (!$valid) $parent=0; }
            $wpdb->insert($this->table('activity_comments'),['activity_id'=>$id,'user_id'=>get_current_user_id(),'parent_id'=>$parent?:null,'comment'=>$comment,'created_at'=>current_time('mysql')]);
        }
        wp_safe_redirect(wp_get_referer()?:home_url('/')); exit;
    }

    private function render_social_actions($activity) {
        global $wpdb; $id=(int)$activity->id; $uid=get_current_user_id();
        $likes=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table('activity_likes')} WHERE activity_id=%d",$id));
        $liked=$uid ? (int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table('activity_likes')} WHERE activity_id=%d AND user_id=%d",$id,$uid)) : 0;
        $comments=$wpdb->get_results($wpdb->prepare("SELECT c.*,u.display_name FROM {$this->table('activity_comments')} c LEFT JOIN {$wpdb->users} u ON u.ID=c.user_id WHERE c.activity_id=%d ORDER BY c.created_at ASC",$id));
        ob_start(); ?>
        <div class="kc-social-actions"><div class="kc-social-like-row"><?php if(is_user_logged_in()): ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_activity_like"><input type="hidden" name="activity_id" value="<?php echo esc_attr($id); ?>"><?php echo $this->form_nonce('kc_activity_like_'.$id); ?><button class="kc-button" type="submit"><?php echo $liked?'♥ Liked':'♡ Like'; ?></button></form><?php endif; ?><span><?php echo esc_html(number_format_i18n($likes)); ?> likes · <?php echo esc_html(number_format_i18n(count($comments))); ?> comments</span></div>
        <?php if($comments): ?><div class="kc-social-comments"><?php foreach($comments as $c): ?><div class="kc-social-comment <?php echo $c->parent_id?'is-reply':''; ?>"><strong><?php echo esc_html($c->display_name?:'Member'); ?></strong><p><?php echo nl2br(esc_html($c->comment)); ?></p><time><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'),$c->created_at)); ?></time><?php if(is_user_logged_in()): ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kc-social-reply-form"><input type="hidden" name="action" value="kc_activity_comment"><input type="hidden" name="activity_id" value="<?php echo esc_attr($id); ?>"><input type="hidden" name="parent_id" value="<?php echo esc_attr($c->id); ?>"><?php echo $this->form_nonce('kc_activity_comment_'.$id); ?><input name="comment" maxlength="3000" required placeholder="Write a reply"><button type="submit">Reply</button></form><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
        <?php if(is_user_logged_in()): ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kc-social-comment-form"><input type="hidden" name="action" value="kc_activity_comment"><input type="hidden" name="activity_id" value="<?php echo esc_attr($id); ?>"><?php echo $this->form_nonce('kc_activity_comment_'.$id); ?><textarea name="comment" rows="2" maxlength="3000" required placeholder="Write a comment..."></textarea><button class="kc-button" type="submit">Comment</button></form><?php endif; ?></div>
        <?php return ob_get_clean();
    }

    public function handle_activity_repost() {
        if (!is_user_logged_in()) wp_die('Login required to repost an activity.');
        $id=absint($_POST['activity_id']??0);
        $nonce=sanitize_text_field(wp_unslash($_POST['_kc_nonce']??''));
        if (!$id || !wp_verify_nonce($nonce,'kc_activity_repost_'.$id)) wp_die('Security check failed.');
        global $wpdb;
        $activity=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table('activities')} WHERE id=%d",$id));
        if (!$activity || !$this->can_view_activity($activity) || $activity->status!=='approved') wp_die('This activity cannot be reposted.');
        $table=$this->table('activity_reposts'); $uid=get_current_user_id();
        $exists=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE activity_id=%d AND user_id=%d",$id,$uid));
        if ($exists) $wpdb->delete($table,['activity_id'=>$id,'user_id'=>$uid],['%d','%d']);
        else $wpdb->insert($table,['activity_id'=>$id,'user_id'=>$uid,'created_at'=>current_time('mysql')],['%d','%d','%s']);
        wp_safe_redirect(wp_get_referer()?:home_url('/reposting/')); exit;
    }

    private function render_repost_control($activity_id) {
        if (!is_user_logged_in()) return '';
        global $wpdb; $uid=get_current_user_id();
        $count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table('activity_reposts')} WHERE activity_id=%d",$activity_id));
        $mine=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->table('activity_reposts')} WHERE activity_id=%d AND user_id=%d",$activity_id,$uid));
        ob_start(); ?>
        <div class="kc-repost-control"><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_activity_repost"><input type="hidden" name="activity_id" value="<?php echo esc_attr($activity_id); ?>"><?php echo $this->form_nonce('kc_activity_repost_'.$activity_id); ?><button type="submit" class="kc-button kc-repost-button"><?php echo $mine?'✓ Reposted':'↗ Repost'; ?></button></form><span><?php echo esc_html(number_format_i18n($count)); ?> reposts</span></div>
        <?php return ob_get_clean();
    }

    public function reposting_shortcode($wrap_portal = true) {
        global $wpdb;
        $rows=$wpdb->get_results("SELECT a.*,u.display_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} u ON u.ID=a.submitted_by_user_id WHERE a.status='approved' AND a.visibility='public' ORDER BY a.created_at DESC LIMIT 100");
        ob_start(); ?>
        <div class="kc-activity-feed-wrap kc-reposting-page"><section class="kc-vd-card kc-feed-intro"><div><span class="kc-vd-eyebrow">COMMUNITY AMPLIFICATION</span><h2>Reposting Page</h2><p>Share approved public activities with your network to help community work reach more people.</p></div></section>
        <section class="kc-feed-list" aria-label="Approved public activities for reposting">
        <?php if ($rows): foreach($rows as $activity): $author_id=(int)$activity->submitted_by_user_id; ?><article class="kc-feed-post"><header class="kc-feed-post-head"><img src="<?php echo esc_url(get_avatar_url($author_id?: (int)$activity->volunteer_user_id,['size'=>96])); ?>" alt="" loading="lazy"><div class="kc-feed-author"><strong><?php echo esc_html($activity->display_name?:'SKT Vikas Member'); ?></strong><time><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'),$activity->created_at)); ?></time></div><span class="kc-status is-approved">Approved Public</span></header><div class="kc-feed-post-body"><h3><?php echo esc_html($activity->title); ?></h3><p><?php echo nl2br(esc_html($activity->description)); ?></p><div class="kc-feed-meta"><span><?php echo esc_html($activity->category?:'Activity'); ?></span><span><?php echo esc_html(mysql2date(get_option('date_format'),$activity->activity_date)); ?></span><span><?php echo esc_html(number_format_i18n((int)$activity->people_reached)); ?> people reached</span></div><?php echo $this->activity_media_links((int)$activity->id); ?></div><?php echo $this->render_repost_control((int)$activity->id); ?></article><?php endforeach; else: ?><div class="kc-vd-card kc-vd-empty">No approved public activities are available for reposting yet.</div><?php endif; ?>
        </section></div>
        <?php $content=ob_get_clean(); return (is_user_logged_in() && $wrap_portal) ? $this->wrap_portal_page($content,'reposting') : $content;
    }

    /** Shared Activity Feed: scope records by the logged-in user's role and team. */
    public function activity_feed_shortcode() {
        global $wpdb;
        $uid=get_current_user_id(); $user=wp_get_current_user();
        $is_admin=is_user_logged_in() && (current_user_can(self::CAP_ADMIN)||current_user_can('manage_options'));
        $is_volunteer=is_user_logged_in() && in_array('kc_volunteer',(array)$user->roles,true);
        $is_member=is_user_logged_in() && in_array('kc_team_member',(array)$user->roles,true);
        if (is_user_logged_in() && !$is_admin && !$is_volunteer && !$is_member) return '<div class="kc-panel">Your account does not have access to the Activity Feed.</div>';
        $where=[]; $args=[];
        if (!$is_admin) {
            if (!$uid) $where[]="a.status='approved' AND a.visibility='public'";
            else {
                $owner=$uid;
                if ($is_member) $owner=(int)$wpdb->get_var($wpdb->prepare("SELECT t.volunteer_user_id FROM {$this->table('team_members')} m INNER JOIN {$this->table('teams')} t ON t.id=m.team_id WHERE m.user_id=%d AND m.status IN ('active','approved') ORDER BY m.id DESC LIMIT 1",$uid));
                if ($is_member && !$owner) return '<div class="kc-panel">Your approved team membership could not be verified.</div>';
                $where[]="a.volunteer_user_id=%d AND (a.status='approved' OR a.submitted_by_user_id=%d OR (a.team_member_id IS NOT NULL AND %d=1))";
                array_push($args,$owner,$uid,$is_volunteer?1:0);
            }
        }
        $category=sanitize_text_field(wp_unslash($_GET['kc_feed_category']??''));
        $status=sanitize_key(wp_unslash($_GET['kc_feed_status']??''));
        if ($category!=='') { $where[]='a.category=%s'; $args[]=$category; }
        if ($is_admin && in_array($status,['pending','approved','rejected','changes_requested'],true)) { $where[]='a.status=%s'; $args[]=$status; }
        $sql="SELECT a.*,u.display_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} u ON u.ID=a.submitted_by_user_id";
        if ($where) $sql.=' WHERE '.implode(' AND ',$where);
        $sql.=' ORDER BY a.created_at DESC LIMIT 100';
        $rows=$args?$wpdb->get_results($wpdb->prepare($sql,$args)):$wpdb->get_results($sql);
        $categories=$wpdb->get_col("SELECT DISTINCT category FROM {$this->table('activities')} WHERE category<>'' ORDER BY category ASC");
        ob_start(); ?>
        <div class="kc-activity-feed-wrap"><section class="kc-vd-card kc-feed-intro"><div><span class="kc-vd-eyebrow">COMMUNITY UPDATES</span><h2>Social Activity Feed</h2><p>Activities shared by your team and community.</p></div></section>
        <form class="kc-feed-filters" method="get"><label>Category <select name="kc_feed_category"><option value="">All categories</option><?php foreach($categories as $cat): ?><option value="<?php echo esc_attr($cat); ?>" <?php selected($category,$cat); ?>><?php echo esc_html($cat); ?></option><?php endforeach; ?></select></label><?php if($is_admin): ?><label>Status <select name="kc_feed_status"><option value="">All statuses</option><?php foreach(['pending','approved','rejected','changes_requested'] as $st): ?><option value="<?php echo esc_attr($st); ?>" <?php selected($status,$st); ?>><?php echo esc_html(ucwords(str_replace('_',' ',$st))); ?></option><?php endforeach; ?></select></label><?php endif; ?><button class="kc-button" type="submit">Apply Filters</button><a class="kc-button" href="<?php echo esc_url(remove_query_arg(['kc_feed_category','kc_feed_status'])); ?>">Clear</a></form>
        <?php if($is_volunteer || $is_member): echo $this->activity_submission_shortcode(false); endif; ?>
        <section class="kc-feed-list" aria-label="Social Activity Feed"><?php if($rows): foreach($rows as $activity): $author_id=(int)$activity->submitted_by_user_id; $author_name=$activity->display_name?:'SKT Vikas Member'; $avatar=get_avatar_url($author_id?: (int)$activity->volunteer_user_id,['size'=>96]); ?>
        <article class="kc-feed-post"><header class="kc-feed-post-head"><img src="<?php echo esc_url($avatar); ?>" alt="" loading="lazy"><div class="kc-feed-author"><strong><?php echo esc_html($author_name); ?></strong><time><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'),$activity->created_at)); ?></time></div><?php if($is_admin || (int)$activity->submitted_by_user_id===$uid): ?><span class="kc-status kc-feed-status is-<?php echo esc_attr(sanitize_html_class($activity->status)); ?>"><?php echo esc_html(ucwords(str_replace('_',' ',$activity->status))); ?></span><?php endif; ?></header>
        <div class="kc-feed-post-body"><h3><?php echo esc_html($activity->title); ?></h3><p><?php echo nl2br(esc_html($activity->description)); ?></p><div class="kc-feed-meta"><span><?php echo esc_html($activity->category?:'Activity'); ?></span><span><?php echo esc_html(mysql2date(get_option('date_format'),$activity->activity_date)); ?></span><span><?php echo esc_html(number_format_i18n((int)$activity->people_reached)); ?> people reached</span></div><?php echo $this->activity_media_links((int)$activity->id); ?></div><?php echo $this->render_social_actions($activity); ?><?php if($activity->status==='approved' && $activity->visibility==='public') echo $this->render_repost_control((int)$activity->id); ?>
        </article><?php endforeach; else: ?><div class="kc-vd-card kc-vd-empty">No activities are available for these filters.</div><?php endif; ?></section></div>
        <?php return is_user_logged_in() ? $this->wrap_portal_page(ob_get_clean(),'history') : ob_get_clean();
    }

    private function activity_media_links($activity_id) {
        global $wpdb;
        $items = $wpdb->get_results($wpdb->prepare("SELECT attachment_id, media_type FROM {$this->table('activity_media')} WHERE activity_id=%d ORDER BY id ASC", $activity_id));
        if (!$items) return '';
        $html = '<div class="kc-activity-media-preview">';
        foreach ($items as $item) {
            $attachment_id = (int)$item->attachment_id;
            $url = wp_get_attachment_url($attachment_id);
            if (!$url) continue;
            if ($item->media_type === 'video') {
                $html .= '<div class="kc-feed-media-item kc-feed-video"><video controls preload="metadata" playsinline src="' . esc_url($url) . '">Your browser does not support video playback.</video></div>';
            } else {
                $image = wp_get_attachment_image($attachment_id, 'large', false, ['class'=>'kc-feed-media-image','loading'=>'lazy']);
                if ($image) $html .= '<div class="kc-feed-media-item kc-feed-image"><a href="' . esc_url($url) . '" target="_blank" rel="noopener">' . $image . '</a></div>';
                else $html .= '<div class="kc-feed-media-item"><a href="' . esc_url($url) . '" target="_blank" rel="noopener">View attachment</a></div>';
            }
        }
        return $html . '</div>';
    }

    private function get_plugin_ui_settings() {
        $defaults = ['font_family'=>'Fredoka','heading_size'=>22,'subheading_size'=>18,'text_size'=>16,'button_size'=>16,'heading_color'=>'#102748','text_color'=>'#172b45','primary_color'=>'#0b3768','button_color'=>'#f47700','button_text_color'=>'#ffffff'];
        $saved = get_option('kc_vm_ui_settings', []);
        return wp_parse_args(is_array($saved) ? $saved : [], $defaults);
    }

    public function handle_save_plugin_settings() {
        if (!(current_user_can(self::CAP_ADMIN) || current_user_can('manage_options'))) wp_die('Permission denied.');
        check_admin_referer('kc_save_plugin_settings');
        $allowed_fonts = ['Fredoka','Arial','Roboto','Open Sans','Lato','Montserrat','Poppins','Inter',' system-ui'];
        $font = isset($_POST['font_family']) ? sanitize_text_field(wp_unslash($_POST['font_family'])) : 'Fredoka';
        if (!in_array($font, $allowed_fonts, true)) $font = 'Fredoka';
        $settings = [
            'font_family'=>$font,
            'heading_size'=>max(16,min(40,absint($_POST['heading_size']??22))),
            'subheading_size'=>max(14,min(32,absint($_POST['subheading_size']??18))),
            'text_size'=>max(12,min(24,absint($_POST['text_size']??16))),
            'button_size'=>max(12,min(24,absint($_POST['button_size']??16))),
        ];
        foreach (['heading_color','text_color','primary_color','button_color','button_text_color'] as $key) {
            $value = sanitize_hex_color(wp_unslash($_POST[$key] ?? ''));
            $settings[$key] = $value ?: '#172b45';
        }
        update_option('kc_vm_ui_settings', $settings, false);
        wp_safe_redirect(add_query_arg(['page'=>'kc-plugin-settings','kc_settings_saved'=>'1'], admin_url('admin.php'))); exit;
    }

    public function handle_admin_reassign_member() {
        if (!(current_user_can(self::CAP_ADMIN) || current_user_can('manage_options'))) wp_die('Permission denied.');
        check_admin_referer('kc_admin_reassign_member');
        global $wpdb;
        $member_id = absint($_POST['member_id'] ?? 0);
        $team_id = absint($_POST['team_id'] ?? 0);
        $member = $wpdb->get_row($wpdb->prepare("SELECT id,user_id,team_id FROM {$this->table('team_members')} WHERE id=%d", $member_id));
        if (!$member) wp_die('Team member not found.');
        if ($team_id) {
            $team = $wpdb->get_row($wpdb->prepare("SELECT id,volunteer_user_id FROM {$this->table('teams')} WHERE id=%d AND status='active'", $team_id));
            if (!$team) wp_die('Selected team is invalid.');
        } else { $team = null; }
        $updated = $wpdb->update($this->table('team_members'), ['team_id'=>$team_id], ['id'=>$member_id], ['%d'], ['%d']);
        if ($updated !== false && !empty($member->user_id)) {
            update_user_meta((int)$member->user_id, 'kc_team_id', $team_id);
            if ($team) update_user_meta((int)$member->user_id, 'kc_team_member_volunteer_id', (int)$team->volunteer_user_id);
            else delete_user_meta((int)$member->user_id, 'kc_team_member_volunteer_id');
        }
        $this->audit(get_current_user_id(), $team_id ? 'team_member_transferred' : 'team_member_unassigned', 'team_member', $member_id, $team_id ? 'Admin changed team assignment to team #' . $team_id : 'Admin removed team assignment');
        wp_safe_redirect(add_query_arg(['kc_admin_section'=>'members','kc_member_assignment'=>'saved'], home_url('/admin-dashboard/'))); exit;
    }

    public function admin_menu() {
        add_menu_page('Karam Chand Volunteer Management', 'Volunteers', self::CAP_ADMIN, 'kc-volunteers', [$this, 'admin_page'], 'dashicons-groups', 26);
        add_submenu_page('kc-volunteers', 'Dashboard', 'Dashboard', self::CAP_ADMIN, 'kc-volunteers', [$this, 'admin_page']);
        add_submenu_page('kc-volunteers', 'All Volunteers', 'All Volunteers', self::CAP_ADMIN, 'kc-all-volunteers', [$this, 'admin_volunteers_page']);
        add_submenu_page('kc-volunteers', 'Team Members', 'Team Members', self::CAP_ADMIN, 'kc-team-members', [$this, 'admin_team_page']);
        add_submenu_page('kc-volunteers', 'Activity Reviews', 'Activity Reviews', self::CAP_ADMIN, 'kc-activity-reviews', [$this, 'admin_activity_page']);
        add_submenu_page('kc-volunteers', 'Registration Requests', 'Registration Requests', self::CAP_ADMIN, 'kc-registration-requests', [$this, 'admin_registration_page']);
        add_submenu_page('kc-volunteers', 'Team Member Inquiries', 'Team Member Inquiries', self::CAP_ADMIN, 'kc-inquiries', [$this, 'admin_inquiries_page']);
        add_submenu_page('kc-volunteers', 'Locations', 'Locations', self::CAP_ADMIN, 'kc-locations', [$this, 'admin_locations_page']);
        add_submenu_page('kc-volunteers', 'Reports', 'Reports', self::CAP_ADMIN, 'kc-reports', [$this, 'admin_reports_page']);
        add_submenu_page('kc-volunteers', 'Plugin Settings', 'Settings', self::CAP_ADMIN, 'kc-plugin-settings', [$this, 'admin_plugin_settings_page']);
    }

    public function admin_plugin_settings_page() {
        if (!(current_user_can(self::CAP_ADMIN) || current_user_can('manage_options'))) return;
        $ui = $this->get_plugin_ui_settings();
        echo '<div class="wrap"><h1>Volunteer Plugin Settings – Appearance</h1><p>Manage typography and colors used across volunteer, team member and admin portal screens.</p>';
        if (isset($_GET['kc_settings_saved'])) echo '<div class="notice notice-success is-dismissible"><p>Settings saved successfully.</p></div>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="kc_save_plugin_settings">';
        wp_nonce_field('kc_save_plugin_settings');
        echo '<table class="form-table"><tbody>';
        echo '<tr><th><label for="kc-font-family">Font Family</label></th><td><select id="kc-font-family" name="font_family">';
        foreach (['Fredoka','Arial','Roboto','Open Sans','Lato','Montserrat','Poppins','Inter'] as $font) echo '<option value="'.esc_attr($font).'" '.selected($ui['font_family'],$font,false).'>'.esc_html($font).'</option>';
        echo '</select></td></tr>';
        foreach (['heading_size'=>'Main Heading Size (px)','subheading_size'=>'Subheading Size (px)','text_size'=>'Body Text Size (px)','button_size'=>'Button Text Size (px)'] as $key=>$label) echo '<tr><th><label for="'.esc_attr($key).'">'.esc_html($label).'</label></th><td><input id="'.esc_attr($key).'" type="number" name="'.esc_attr($key).'" min="12" max="40" value="'.esc_attr($ui[$key]).'"></td></tr>';
        foreach (['heading_color'=>'Heading Color','text_color'=>'Text Color','primary_color'=>'Primary / Sidebar Color','button_color'=>'Button Background','button_text_color'=>'Button Text Color'] as $key=>$label) echo '<tr><th><label for="'.esc_attr($key).'">'.esc_html($label).'</label></th><td><input id="'.esc_attr($key).'" type="color" name="'.esc_attr($key).'" value="'.esc_attr($ui[$key]).'"></td></tr>';
        echo '</tbody></table><p><button class="button button-primary" type="submit">Save Appearance Settings</button></p></form></div>';
    }

    public function admin_page() {
        if (!current_user_can(self::CAP_ADMIN)) return;
        global $wpdb;
        $volunteers = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table('volunteer_profiles')} WHERE status = 'active'");
        $members = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table('team_members')} WHERE status = 'active'");
        $activities = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table('activities')}");
        $pending = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$this->table('activities')} WHERE status = 'pending'");
        echo '<div class="wrap"><h1>Karam Chand Volunteer Management</h1><p>Overview of volunteer teams and activities.</p><div class="kc-admin-stats">';
        foreach ([['Active Volunteers',$volunteers],['Team Members',$members],['Activities',$activities],['Pending Reviews',$pending]] as $item) {
            echo '<div class="kc-admin-card"><span>' . esc_html($item[0]) . '</span><strong>' . esc_html(number_format_i18n($item[1])) . '</strong></div>';
        }
        echo '</div><p><a class="button button-primary" href="' . esc_url(admin_url('admin.php?page=kc-activity-reviews')) . '">Review Activities</a> <a class="button" href="' . esc_url(admin_url('admin.php?page=kc-registration-requests')) . '">Review Registrations</a></p></div>';
    }

    public function admin_volunteers_page() {
        if (!current_user_can(self::CAP_ADMIN)) return;
        global $wpdb;
        $rows = $wpdb->get_results("SELECT p.*, u.display_name, u.user_email FROM {$this->table('volunteer_profiles')} p LEFT JOIN {$wpdb->users} u ON p.user_id=u.ID ORDER BY p.created_at DESC LIMIT 500");
        echo '<div class="wrap"><h1>All Volunteers</h1><p>Volunteer accounts and profile information. Registration approvals are managed in Registration Requests.</p><table class="widefat striped"><thead><tr><th>Name</th><th>Email</th><th>Volunteer ID</th><th>Phone</th><th>Status</th><th>Joined</th></tr></thead><tbody>';
        if ($rows) foreach ($rows as $row) {
            echo '<tr><td>' . esc_html($row->display_name ?: 'Unknown') . '</td><td>' . esc_html($row->user_email) . '</td><td>' . esc_html($row->volunteer_code) . '</td><td>' . esc_html($row->phone ?: '—') . '</td><td>' . esc_html(ucfirst($row->status)) . '</td><td>' . esc_html(mysql2date(get_option('date_format'), $row->created_at)) . '</td></tr>';
        } else { echo '<tr><td colspan="6">No volunteer profiles found.</td></tr>'; }
        echo '</tbody></table></div>';
    }

    public function admin_team_page() {
        if (!current_user_can(self::CAP_ADMIN)) return;
        global $wpdb;
        $rows = $wpdb->get_results("SELECT m.*, t.team_name, t.team_code, u.display_name AS volunteer_name FROM {$this->table('team_members')} m LEFT JOIN {$this->table('teams')} t ON m.team_id=t.id LEFT JOIN {$wpdb->users} u ON t.volunteer_user_id=u.ID ORDER BY m.created_at DESC LIMIT 500");
        echo '<div class="wrap"><h1>Team Members</h1><p>All members added to volunteer teams.</p><table class="widefat striped"><thead><tr><th>Member</th><th>Phone</th><th>Email</th><th>Team</th><th>Volunteer</th><th>Status</th><th>Added</th><th>Approval</th></tr></thead><tbody>';
        if ($rows) foreach ($rows as $row) {
            echo '<tr><td>' . esc_html($row->full_name) . '</td><td>' . esc_html($row->phone ?: '—') . '</td><td>' . esc_html($row->email ?: '—') . '</td><td>' . esc_html($row->team_name ?: '—') . '</td><td>' . esc_html($row->volunteer_name ?: '—') . '</td><td>' . esc_html(ucfirst($row->status)) . '</td><td>' . esc_html(mysql2date(get_option('date_format'), $row->created_at)) . '</td><td>' . (in_array($row->status, ['pending','rejected'], true) ? '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="kc_review_member"><input type="hidden" name="member_id" value="' . esc_attr($row->id) . '">' . $this->form_nonce('kc_review_member') . '<button class="button button-primary" name="status" value="active">Approve</button> <button class="button" name="status" value="rejected">Reject</button></form>' : '—') . '</td></tr>';
        } else { echo '<tr><td colspan="8">No team members found.</td></tr>'; }
        echo '</tbody></table></div>';
    }

    /** Render one team-member inquiry using the supplied social-feed reference layout. */
    private function render_inquiry_feed_post($inquiry) {
        global $wpdb;
        $id = (int) $inquiry->id;
        $member_id = (int) ($inquiry->member_user_id ?? 0);
        $reply_count = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->table('messages')} WHERE context_type=%s AND context_id=%d",
            'inquiry', $id
        ));
        $status = !empty($inquiry->status) ? ucwords(str_replace('_', ' ', $inquiry->status)) : ($reply_count > 0 ? 'Replied' : 'Pending');
        ob_start(); ?>
        <article class="kc-inquiry-feed-post">
          <header class="kc-inquiry-feed-author">
            <?php echo get_avatar($member_id, 48, '', $inquiry->member_name ?: 'Team Member', ['class' => 'kc-inquiry-avatar']); ?>
            <div class="kc-inquiry-feed-author-details">
              <strong><?php echo esc_html($inquiry->member_name ?: 'Unknown Team Member'); ?></strong>
              <time><?php echo esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $inquiry->created_at)); ?></time>
            </div>
            <span class="kc-inquiry-feed-status is-<?php echo esc_attr(strtolower($status)); ?>"><?php echo esc_html($status); ?></span>
          </header>
          <div class="kc-inquiry-feed-content">
            <h3><?php echo esc_html($inquiry->subject ?: 'Member Inquiry'); ?></h3>
            <p><?php echo nl2br(esc_html($inquiry->message)); ?></p>
          </div>
          <div class="kc-inquiry-feed-meta">
            <span>Volunteer: <?php echo esc_html($inquiry->volunteer_name ?: '—'); ?></span>
            <span><?php echo esc_html(number_format_i18n($reply_count) . ' comments'); ?></span>
          </div>
          <?php if (!empty($inquiry->review_comment)): ?><p class="kc-my-activity-review"><strong>Review note:</strong> <?php echo esc_html($inquiry->review_comment); ?></p><?php endif; ?>
          <?php if (current_user_can(self::CAP_ADMIN) || current_user_can('manage_options') || (in_array('kc_volunteer', (array)wp_get_current_user()->roles, true) && (int)$inquiry->volunteer_user_id === get_current_user_id())): ?>
            <?php if (empty($inquiry->status) || $inquiry->status === 'pending'): ?><form class="kc-review-controls-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_review_inquiry"><input type="hidden" name="inquiry_id" value="<?php echo esc_attr($id); ?>"><?php echo $this->form_nonce('kc_review_inquiry'); ?><label class="kc-review-comment-label">Review Comment<textarea name="review_comment" rows="3" placeholder="Optional review note..."></textarea></label><div class="kc-review-decision-row"><button class="kc-button kc-review-approve" name="status" value="approved">Approve</button><button class="kc-button kc-button-muted kc-review-reject" name="status" value="rejected">Reject</button></div></form><?php endif; ?>
          <?php endif; ?>
          <div class="kc-inquiry-feed-thread"><?php echo $this->render_thread('inquiry', $id); ?></div>
        </article>
        <?php ?><script>(function(){if(window.kcSktMenuReadyV2)return;window.kcSktMenuReadyV2=true;function closest(el,sel){return el&&el.nodeType===1&&el.closest?el.closest(sel):null;}function closeMenu(shell){if(!shell)return;shell.classList.remove('kc-skt-nav-open');var toggle=shell.querySelector('.kc-skt-menu-toggle');if(toggle){toggle.setAttribute('aria-expanded','false');toggle.setAttribute('aria-label','Open navigation menu');}}document.addEventListener('click',function(e){var btn=closest(e.target,'.kc-skt-menu-toggle');if(btn){var shell=closest(btn,'.kc-admin-portal-shell');if(!shell)return;e.preventDefault();e.stopPropagation();var open=!shell.classList.contains('kc-skt-nav-open');shell.classList.toggle('kc-skt-nav-open',open);btn.setAttribute('aria-expanded',open?'true':'false');btn.setAttribute('aria-label',open?'Close navigation menu':'Open navigation menu');return;}var link=closest(e.target,'.kc-admin-portal-shell .kc-vd-sidebar a');if(link){closeMenu(closest(link,'.kc-admin-portal-shell'));return;}document.querySelectorAll('.kc-admin-portal-shell.kc-skt-nav-open').forEach(function(shell){if(!shell.contains(e.target))closeMenu(shell);});},true);document.addEventListener('keydown',function(e){if(e.key==='Escape'){document.querySelectorAll('.kc-admin-portal-shell.kc-skt-nav-open').forEach(closeMenu);}});})();</script><?php
        return ob_get_clean();
    }

    public function admin_inquiries_page() {
        if (!current_user_can(self::CAP_ADMIN) && !current_user_can('manage_options')) return;
        global $wpdb;
        $rows = $wpdb->get_results("SELECT i.*, mu.display_name AS member_name, mu.ID AS member_user_id, vu.display_name AS volunteer_name FROM {$this->table('inquiries')} i LEFT JOIN {$wpdb->users} mu ON mu.ID=i.member_user_id LEFT JOIN {$wpdb->users} vu ON vu.ID=i.volunteer_user_id ORDER BY i.created_at DESC LIMIT 500");
        echo '<div class="wrap kc-admin-inquiry-feed-wrap"><h1>Team Member Inquiry Feed</h1><p>Inquiries appear as posts. Admin replies are available in each conversation.</p><div class="kc-admin-inquiry-feed">';
        if ($rows) foreach ($rows as $row) {
            echo $this->render_inquiry_feed_post($row);
        } else {
            echo '<div class="kc-vd-empty">No inquiries have been submitted yet.</div>';
        }
        echo '</div></div>';
    }

    public function admin_locations_page() {
        if (!current_user_can(self::CAP_ADMIN)) return;
        global $wpdb;
        $table=$this->table('locations');
        $edit_id=isset($_GET['edit_location'])?absint($_GET['edit_location']):0;
        $editing=$edit_id?$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$edit_id)):null;
        $rows=$wpdb->get_results("SELECT l.*,p.name AS parent_name FROM {$table} l LEFT JOIN {$table} p ON l.parent_id=p.id ORDER BY l.location_type ASC,l.name ASC LIMIT 2000");
        $parents=$wpdb->get_results("SELECT id,name,location_type FROM {$table} ORDER BY location_type,name LIMIT 2000");
        echo '<div class="wrap"><h1>Locations</h1><p>Add, edit, delete, or merge location records. Deletion is blocked when linked records or child locations exist.</p>';
        echo '<div class="notice notice-warning inline"><p>Assembly cleanup merges Sarkaghat, Sharakaghat and Sharkaghat records into the canonical name Sharkaghat. Take a full database backup before running this operation.</p></div><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" onsubmit="return confirm(\'Merge Sarkaghat, Sharakaghat and Sharkaghat Assembly records? Back up the database first.\')"><input type="hidden" name="action" value="kc_merge_sharkaghat_locations">'.wp_nonce_field('kc_merge_sharkaghat_locations','_wpnonce',true,false).'<button class="button button-primary" type="submit">Merge Assembly Names into Sharkaghat</button></form>';
        echo '<h2>'.($editing?'Edit Location':'Add Location').'</h2><form method="post" action="'.esc_url(admin_url('admin-post.php')).'" class="kc-location-form">';
        echo '<input type="hidden" name="action" value="kc_save_location">'.wp_nonce_field('kc_save_location','_wpnonce',true,false);
        echo '<input type="hidden" name="location_id" value="'.(int)($editing->id??0).'">';
        echo '<p><label>Name <input required type="text" name="name" maxlength="190" value="'.esc_attr($editing->name??'').'" class="regular-text"></label> ';
        echo '<label>Type <select name="location_type" required><option value="">Select type</option>';
        foreach(['assembly'=>'Assembly','tehsil'=>'Tehsil','panchayat'=>'Panchayat','village'=>'Village'] as $type=>$label) echo '<option value="'.esc_attr($type).'" '.selected($editing->location_type??'',$type,false).'>'.esc_html($label).'</option>';
        echo '</select></label> <label>Parent <select name="parent_id"><option value="0">No parent</option>';
        foreach($parents as $parent) { if($editing && (int)$editing->id===(int)$parent->id) continue; echo '<option value="'.(int)$parent->id.'" '.selected((int)($editing->parent_id??0),(int)$parent->id,false).'>'.esc_html($parent->name.' ('.$parent->location_type.')').'</option>'; }
        echo '</select></label> <label>Code <input type="text" name="code" maxlength="60" value="'.esc_attr($editing->code??'').'"></label> <label>Status <select name="status"><option value="active" '.selected($editing->status??'active','active',false).'>Active</option><option value="inactive" '.selected($editing->status??'','inactive',false).'>Inactive</option></select></label> ';
        submit_button($editing?'Update Location':'Add Location','primary','submit',false);
        if($editing) echo ' <a class="button" href="'.esc_url(admin_url('admin.php?page=kc-locations')).'">Cancel</a>';
        echo '</p></form>';
        echo '<h2>Merge Duplicate Locations</h2><p>Choose a source and a target of the same location type. References are reassigned before the source is removed.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="kc_merge_location_duplicate">'.wp_nonce_field('kc_merge_location_duplicate','_wpnonce',true,false).'<label>Duplicate to merge <select required name="source_id"><option value="">Select source</option>';
        foreach($rows as $r) echo '<option value="'.(int)$r->id.'">'.esc_html($r->name.' (#'.$r->id.') '.$r->location_type).'</option>';
        echo '</select></label> <label>Keep this record <select required name="target_id"><option value="">Select target</option>';
        foreach($rows as $r) echo '<option value="'.(int)$r->id.'">'.esc_html($r->name.' (#'.$r->id.') '.$r->location_type).'</option>';
        echo '</select></label> '; submit_button('Merge Duplicate','secondary','submit',false); echo '</form>';
        echo '<h2>All Locations</h2><table class="widefat striped"><thead><tr><th>Location</th><th>Type</th><th>Parent</th><th>Code</th><th>Status</th><th>Actions</th></tr></thead><tbody>';
        if($rows) foreach($rows as $row) {
            $edit=add_query_arg(['page'=>'kc-locations','edit_location'=>(int)$row->id],admin_url('admin.php'));
            echo '<tr><td>'.esc_html($row->name).'</td><td>'.esc_html(ucwords(str_replace('_',' ',$row->location_type))).'</td><td>'.esc_html($row->parent_name?:'—').'</td><td>'.esc_html($row->code?:'—').'</td><td>'.esc_html(ucfirst($row->status)).'</td><td><a class="button button-small" href="'.esc_url($edit).'">Edit</a> <form style="display:inline" method="post" action="'.esc_url(admin_url('admin-post.php')).'" onsubmit="return confirm(\'Delete this location? Deletion will be blocked if records still reference it.\')"><input type="hidden" name="action" value="kc_delete_location"><input type="hidden" name="location_id" value="'.(int)$row->id.'">'.wp_nonce_field('kc_delete_location_'.$row->id,'_wpnonce',true,false).'<button class="button button-small" type="submit">Delete</button></form></td></tr>';
        } else echo '<tr><td colspan="6">No locations found.</td></tr>';
        echo '</tbody></table></div>';
    }

    public function handle_save_location() {
        if(!current_user_can(self::CAP_ADMIN)) wp_die('Not allowed.');
        check_admin_referer('kc_save_location');
        global $wpdb; $table=$this->table('locations');
        $id=absint($_POST['location_id']??0); $name=sanitize_text_field(wp_unslash($_POST['name']??''));
        $type=sanitize_key(wp_unslash($_POST['location_type']??'')); $parent=absint($_POST['parent_id']??0);
        $code=sanitize_text_field(wp_unslash($_POST['code']??'')); $status=sanitize_key(wp_unslash($_POST['status']??'active'));
        if($name===''||!in_array($type,['assembly','tehsil','panchayat','village'],true)||!in_array($status,['active','inactive'],true)) wp_die('Invalid location data.');
        if($id && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id=%d",$id))) wp_die('Location not found.');
        if($parent && !$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id=%d",$parent))) wp_die('Parent location not found.');
        if($parent===$id && $id) wp_die('A location cannot be its own parent.');
        if($id && $parent && $wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE id=%d AND parent_id=%d",$parent,$id))) wp_die('This parent selection would create a location cycle.');
        $data=['name'=>$name,'location_type'=>$type,'parent_id'=>$parent?:null,'code'=>$code,'status'=>$status];
        if(!$id){
            $duplicate=(int)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$table} WHERE LOWER(TRIM(name))=LOWER(TRIM(%s)) AND location_type=%s AND COALESCE(parent_id,0)=%d LIMIT 1",$name,$type,$parent));
            if($duplicate) wp_die('This location already exists under the selected parent. Please edit the existing record instead of adding a duplicate.');
        }
        $ok=$id?$wpdb->update($table,$data,['id'=>$id]):$wpdb->insert($table,$data);
        if($ok===false) wp_die('Could not save location: '.esc_html($wpdb->last_error));
        wp_safe_redirect(admin_url('admin.php?page=kc-locations&kc_location_saved=1')); exit;
    }

    public function handle_delete_location() {
        if(!current_user_can(self::CAP_ADMIN)) wp_die('Not allowed.');
        $id=absint($_POST['location_id']??0); check_admin_referer('kc_delete_location_'.$id);
        global $wpdb; $table=$this->table('locations');
        $children=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE parent_id=%d",$id));
        $refs=(int)$wpdb->get_var($wpdb->prepare("SELECT (SELECT COUNT(*) FROM {$this->table('volunteer_profiles')} WHERE district_id=%d OR tehsil_id=%d OR panchayat_id=%d OR village_id=%d OR location_id=%d)+(SELECT COUNT(*) FROM {$this->table('team_members')} WHERE tehsil_id=%d OR panchayat_id=%d OR village_id=%d OR location_id=%d)+(SELECT COUNT(*) FROM {$this->table('activities')} WHERE location_id=%d)",$id,$id,$id,$id,$id,$id,$id,$id,$id,$id));
        if($children||$refs) wp_die('Cannot delete this location because child locations or linked records still reference it. Reassign or merge those records first.');
        if($wpdb->delete($table,['id'=>$id])===false) wp_die('Delete failed: '.esc_html($wpdb->last_error));
        wp_safe_redirect(admin_url('admin.php?page=kc-locations&kc_location_deleted=1')); exit;
    }

    public function handle_merge_location_duplicate() {
        if(!current_user_can(self::CAP_ADMIN)) wp_die('Not allowed.');
        check_admin_referer('kc_merge_location_duplicate');
        global $wpdb; $table=$this->table('locations');
        $source=absint($_POST['source_id']??0); $target=absint($_POST['target_id']??0);
        if(!$source||!$target||$source===$target) wp_die('Select two different locations.');
        $s=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$source));
        $t=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id=%d",$target));
        if(!$s||!$t||$s->location_type!==$t->location_type) wp_die('Both locations must exist and have the same type.');
        $ancestor=(int)$t->parent_id; $seen=[];
        while($ancestor && !isset($seen[$ancestor])) {
            if($ancestor===$source) wp_die('Cannot merge a location into one of its descendants.');
            $seen[$ancestor]=true;
            $ancestor=(int)$wpdb->get_var($wpdb->prepare("SELECT parent_id FROM {$table} WHERE id=%d",$ancestor));
        }
        $wpdb->query('START TRANSACTION');
        $ok=true;
        if($wpdb->update($table,['parent_id'=>$target],['parent_id'=>$source])===false) $ok=false;
        $map=[
            'volunteer_profiles'=>['district_id','tehsil_id','panchayat_id','village_id','location_id'],
            'team_members'=>['tehsil_id','panchayat_id','village_id','location_id'],
            'activities'=>['location_id']
        ];
        foreach($map as $suffix=>$cols) foreach($cols as $col) {
            if($wpdb->update($this->table($suffix),[$col=>$target],[$col=>$source])===false) $ok=false;
        }
        if($wpdb->delete($table,['id'=>$source])===false) $ok=false;
        if(!$ok){$wpdb->query('ROLLBACK');wp_die('Merge failed. Changes were rolled back. '.esc_html($wpdb->last_error));}
        $wpdb->query('COMMIT');
        wp_safe_redirect(admin_url('admin.php?page=kc-locations&kc_location_merged=1')); exit;
    }

    public function handle_merge_sharkaghat_locations() {
        if(!current_user_can(self::CAP_ADMIN)) wp_die('You are not allowed to perform this action.');
        check_admin_referer('kc_merge_sharkaghat_locations');
        global $wpdb; $table=$this->table('locations');
        $rows=$wpdb->get_results("SELECT id,name FROM {$table} WHERE LOWER(TRIM(name)) IN ('sarkaghat','sharakaghat','sharkaghat') AND LOWER(REPLACE(location_type,' ','_')) IN ('assembly','assembly_constituency','vidhan_sabha','ac','constituency') ORDER BY CASE WHEN LOWER(TRIM(name))='sharkaghat' THEN 0 ELSE 1 END,id ASC");
        if(!$rows){wp_safe_redirect(add_query_arg('kc_location_merge','none',admin_url('admin.php?page=kc-locations')));exit;}
        $canonical=(int)$rows[0]->id; $ids=array_values(array_unique(array_map('intval',array_column($rows,'id'))));
        $wpdb->query('START TRANSACTION'); $ok=true;
        if($wpdb->update($table,['name'=>'Sharkaghat','location_type'=>'assembly'],['id'=>$canonical])===false)$ok=false;
        foreach($ids as $duplicate){
            if($duplicate===$canonical)continue;
            if($wpdb->update($table,['parent_id'=>$canonical],['parent_id'=>$duplicate])===false)$ok=false;
            foreach(['district_id'] as $col) if($wpdb->update($this->table('volunteer_profiles'),[$col=>$canonical],[$col=>$duplicate])===false)$ok=false;
            if($wpdb->delete($table,['id'=>$duplicate])===false)$ok=false;
        }
        if(!$ok){$wpdb->query('ROLLBACK');wp_die('Assembly merge failed. Changes were rolled back. '.esc_html($wpdb->last_error));}
        $wpdb->query('COMMIT');
        wp_safe_redirect(add_query_arg(['kc_location_merge'=>'success','merged'=>count($ids),'canonical'=>$canonical],admin_url('admin.php?page=kc-locations')));exit;
    }

    public function admin_reports_page() {
        if (!current_user_can(self::CAP_ADMIN)) return;
        global $wpdb;

        $start_date = isset($_GET['kc_report_start']) ? sanitize_text_field(wp_unslash($_GET['kc_report_start'])) : '';
        $end_date   = isset($_GET['kc_report_end']) ? sanitize_text_field(wp_unslash($_GET['kc_report_end'])) : '';
        $status     = isset($_GET['kc_report_status']) ? sanitize_key(wp_unslash($_GET['kc_report_status'])) : '';
        $valid_date = static function($value) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
            $parts = array_map('intval', explode('-', $value));
            return checkdate($parts[1], $parts[2], $parts[0]);
        };
        if ($start_date && !$valid_date($start_date)) $start_date = '';
        if ($end_date && !$valid_date($end_date)) $end_date = '';
        if ($start_date && $end_date && $start_date > $end_date) { $swap = $start_date; $start_date = $end_date; $end_date = $swap; }
        $allowed_statuses = ['pending', 'approved', 'rejected', 'changes_requested'];
        if (!in_array($status, $allowed_statuses, true)) $status = '';

        $activity_where = ['1=1'];
        $activity_args = [];
        if ($start_date) { $activity_where[] = 'activity_date >= %s'; $activity_args[] = $start_date; }
        if ($end_date) { $activity_where[] = 'activity_date <= %s'; $activity_args[] = $end_date; }
        if ($status) { $activity_where[] = 'status = %s'; $activity_args[] = $status; }
        $activity_sql = "SELECT status, COUNT(*) AS total FROM {$this->table('activities')} WHERE " . implode(' AND ', $activity_where) . ' GROUP BY status';
        $activity_statuses = $activity_args ? $wpdb->get_results($wpdb->prepare($activity_sql, $activity_args)) : $wpdb->get_results($activity_sql);

        $registration_statuses = $wpdb->get_results("SELECT status, COUNT(*) AS total FROM {$this->table('registration_requests')} GROUP BY status");
        $volunteer_statuses = $wpdb->get_results("SELECT status, COUNT(*) AS total FROM {$this->table('volunteer_profiles')} GROUP BY status");
        $team_member_statuses = $wpdb->get_results("SELECT status, COUNT(*) AS total FROM {$this->table('team_members')} GROUP BY status");

        echo '<div class="wrap"><h1>Volunteer Reports</h1><p>Summary counts from the current volunteer management database. Activity counts respect the selected date and status filters.</p>';
        echo '<form method="get" style="display:flex;flex-wrap:wrap;gap:12px;align-items:end;margin:16px 0"><input type="hidden" name="page" value="kc-reports"><label>From date<br><input type="date" name="kc_report_start" value="' . esc_attr($start_date) . '"></label><label>To date<br><input type="date" name="kc_report_end" value="' . esc_attr($end_date) . '"></label><label>Activity status<br><select name="kc_report_status"><option value="">All statuses</option>';
        foreach ($allowed_statuses as $option) echo '<option value="' . esc_attr($option) . '" ' . selected($status, $option, false) . '>' . esc_html(ucwords(str_replace('_', ' ', $option))) . '</option>';
        echo '</select></label><button class="button button-primary">Apply Filters</button><a class="button" href="' . esc_url(admin_url('admin.php?page=kc-reports')) . '">Clear</a></form>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:12px 0"><input type="hidden" name="action" value="kc_export_activity_report"><input type="hidden" name="start_date" value="' . esc_attr($start_date) . '"><input type="hidden" name="end_date" value="' . esc_attr($end_date) . '"><input type="hidden" name="status" value="' . esc_attr($status) . '">' . wp_nonce_field('kc_export_activity_report', '_kc_report_nonce', true, false) . '<button class="button">Export Activities CSV</button></form>';
        echo '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:20px;max-width:1100px">';
        foreach ([['Activity Status', $activity_statuses], ['Registration Status', $registration_statuses], ['Volunteer Status', $volunteer_statuses], ['Team Member Status', $team_member_statuses]] as $group) {
            echo '<section style="background:#fff;border:1px solid #dcdcde;padding:18px;border-radius:8px"><h2 style="margin-top:0">' . esc_html($group[0]) . '</h2><table class="widefat striped"><thead><tr><th>Status</th><th>Count</th></tr></thead><tbody>';
            if ($group[1]) foreach ($group[1] as $item) echo '<tr><td>' . esc_html(ucwords(str_replace('_', ' ', $item->status))) . '</td><td>' . esc_html(number_format_i18n((int) $item->total)) . '</td></tr>';
            else echo '<tr><td colspan="2">No records for this selection.</td></tr>';
            echo '</tbody></table></section>';
        }
        echo '</div></div>';
    }

    /** Admin-only, nonce-protected activity CSV export with spreadsheet-formula neutralization. */
    public function handle_export_activity_report() {
        if (!current_user_can(self::CAP_ADMIN)) wp_die(esc_html__('You do not have permission to export reports.', 'kc-volunteer-management'));
        check_admin_referer('kc_export_activity_report', '_kc_report_nonce');

        $start_date = sanitize_text_field(wp_unslash($_POST['start_date'] ?? ''));
        $end_date = sanitize_text_field(wp_unslash($_POST['end_date'] ?? ''));
        $status = sanitize_key(wp_unslash($_POST['status'] ?? ''));
        $valid_date = static function($value) {
            if ($value === '') return true;
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) return false;
            $parts = array_map('intval', explode('-', $value));
            return checkdate($parts[1], $parts[2], $parts[0]);
        };
        if (!$valid_date($start_date) || !$valid_date($end_date) || ($start_date && $end_date && $start_date > $end_date)) wp_die(esc_html__('Invalid date range.', 'kc-volunteer-management'));
        if ($status !== '' && !in_array($status, ['pending', 'approved', 'rejected', 'changes_requested'], true)) wp_die(esc_html__('Invalid activity status.', 'kc-volunteer-management'));

        global $wpdb;
        $where = ['1=1']; $args = [];
        if ($start_date) { $where[] = 'a.activity_date >= %s'; $args[] = $start_date; }
        if ($end_date) { $where[] = 'a.activity_date <= %s'; $args[] = $end_date; }
        if ($status) { $where[] = 'a.status = %s'; $args[] = $status; }
        $sql = "SELECT a.id, a.activity_date, a.title, a.category, a.description, a.people_reached, a.status, a.visibility, u.display_name AS submitted_by FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} u ON u.ID = a.submitted_by_user_id WHERE " . implode(' AND ', $where) . ' ORDER BY a.activity_date DESC, a.id DESC LIMIT 10000';
        $rows = $args ? $wpdb->get_results($wpdb->prepare($sql, $args), ARRAY_A) : $wpdb->get_results($sql, ARRAY_A);

        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=kc-activity-report-' . gmdate('Y-m-d') . '.csv');
        $out = fopen('php://output', 'w');
        if ($out === false) wp_die(esc_html__('Could not create CSV export.', 'kc-volunteer-management'));
        // UTF-8 BOM helps spreadsheet applications display Hindi and other Unicode text.
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Activity ID', 'Activity Date', 'Title', 'Category', 'Description', 'People Reached', 'Status', 'Visibility', 'Submitted By']);
        foreach ((array) $rows as $row) {
            $values = array_values($row);
            foreach ($values as &$value) {
                $value = (string) $value;
                if ($value !== '' && preg_match('/^[\s\x00-\x1F]*[=+@\-]/u', $value)) $value = "'" . $value;
            }
            unset($value);
            fputcsv($out, $values);
        }
        fclose($out);
        exit;
    }

    /** Render an activity in the same social-feed card layout used by My Activities. */
    private function render_activity_review_card($activity) {
        $activity_id = (int) $activity->id;
        $submitter_id = (int) ($activity->submitted_by_user_id ?? 0);
        $submitter_name = !empty($activity->submitter_name) ? $activity->submitter_name : (!empty($activity->display_name) ? $activity->display_name : 'SKT Vikas Member');
        $avatar = get_avatar_url($submitter_id ?: (int) ($activity->volunteer_user_id ?? get_current_user_id()), ['size' => 96]);
        ob_start(); ?>
        <article class="kc-feed-post kc-review-activity-card">
          <header class="kc-feed-post-head">
            <img src="<?php echo esc_url($avatar); ?>" alt="" loading="lazy">
            <div class="kc-feed-author"><strong><?php echo esc_html($submitter_name); ?></strong><time><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'), $activity->created_at)); ?></time></div>
            <span class="kc-status kc-feed-status is-<?php echo esc_attr(sanitize_html_class($activity->status)); ?>"><?php echo esc_html(ucwords(str_replace('_', ' ', $activity->status))); ?></span>
          </header>
          <div class="kc-feed-post-body">
            <h3><?php echo esc_html($activity->title); ?></h3>
            <p><?php echo nl2br(esc_html($activity->description)); ?></p>
            <div class="kc-feed-meta">
              <span><?php echo esc_html($activity->category ?: 'Activity'); ?></span>
              <span><?php echo esc_html(mysql2date(get_option('date_format'), $activity->activity_date)); ?></span>
              <span><?php echo esc_html(number_format_i18n((int) $activity->people_reached)); ?> people reached</span>
              <span>Visibility: <?php echo esc_html(ucfirst($activity->visibility ?? 'team')); ?></span>
              <?php if (!empty($activity->volunteer_name)): ?><span>Volunteer: <?php echo esc_html($activity->volunteer_name); ?></span><?php endif; ?>
            </div>
            <?php echo $this->activity_media_links($activity_id); ?>
            <?php if (!empty($activity->admin_comment)): ?><p class="kc-my-activity-review"><strong>Review note:</strong> <?php echo esc_html($activity->admin_comment); ?></p><?php endif; ?>
          </div>
          <?php echo $this->render_social_actions($activity); ?>
          <div class="kc-review-controls">
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="kc-review-controls-form">
              <input type="hidden" name="action" value="kc_review_activity">
              <input type="hidden" name="activity_id" value="<?php echo esc_attr($activity_id); ?>">
              <?php echo $this->form_nonce('kc_review_activity'); ?>
              <?php if (current_user_can(self::CAP_ADMIN) || current_user_can('manage_options')): ?>
                <div class="kc-review-visibility-control">
                  <label for="kc-activity-visibility-<?php echo esc_attr($activity_id); ?>">Public Visibility</label>
                  <select id="kc-activity-visibility-<?php echo esc_attr($activity_id); ?>" name="visibility">
                    <option value="public" <?php selected(($activity->visibility ?? 'team'), 'public'); ?>>Public</option>
                    <option value="team" <?php selected(($activity->visibility ?? 'team'), 'team'); ?>>Team Only</option>
                  </select>
                  <button type="submit" name="save_visibility" value="1" class="kc-button kc-button-muted">Save Visibility</button>
                </div>
              <?php endif; ?>
              <label class="kc-review-comment-label">Review Comment <textarea name="admin_comment" rows="3" placeholder="Write your review comment..."><?php echo esc_textarea($activity->admin_comment ?? ''); ?></textarea></label>
              <div class="kc-review-decision-row"><button type="submit" name="status" value="approved" class="kc-button kc-review-approve">Approve</button><button type="submit" name="status" value="rejected" class="kc-button kc-review-reject">Reject</button><button type="submit" name="status" value="changes_requested" class="kc-button kc-button-muted">Request Changes</button></div>
            </form>
          </div>
        </article>
        <?php return ob_get_clean();
    }

    public function admin_activity_page() {
        if (!current_user_can(self::CAP_ADMIN)) return;
        global $wpdb;
        $rows = $wpdb->get_results("SELECT a.*, vu.display_name AS volunteer_name, su.display_name AS submitter_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} vu ON a.volunteer_user_id = vu.ID LEFT JOIN {$wpdb->users} su ON a.submitted_by_user_id = su.ID ORDER BY a.created_at DESC LIMIT 300");
        echo '<div class="wrap kc-admin-activity-reviews"><h1>Activity Reviews</h1><div class="kc-feed-list">';
        if ($rows) foreach ($rows as $row) echo $this->render_activity_review_card($row);
        else echo '<div class="notice notice-info"><p>No activities found.</p></div>';
        echo '</div></div>';
    }

    public function admin_registration_page() {
        if (!current_user_can(self::CAP_ADMIN)) return;
        global $wpdb;
        $rows = $wpdb->get_results("SELECT r.*, u.user_email FROM {$this->table('registration_requests')} r LEFT JOIN {$wpdb->users} u ON r.user_id = u.ID WHERE r.status = 'pending' ORDER BY r.created_at ASC");
        echo '<div class="wrap"><h1>Volunteer Registration Requests</h1><table class="widefat striped"><thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Submitted</th><th>Decision</th></tr></thead><tbody>';
        if ($rows) foreach ($rows as $row) {
            echo '<tr><td>' . esc_html($row->requested_name) . '</td><td>' . esc_html($row->user_email) . '</td><td>' . esc_html($row->requested_phone) . '</td><td>' . esc_html($row->created_at) . '</td><td><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="kc_update_registration"><input type="hidden" name="request_id" value="' . esc_attr($row->id) . '">' . $this->form_nonce('kc_update_registration') . '<select name="status"><option value="approved">Approve</option><option value="rejected">Reject</option></select> <button class="button button-primary">Save</button></form></td></tr>';
        } else { echo '<tr><td colspan="5">No pending registrations.</td></tr>'; }
        echo '</tbody></table></div>';
    }

    public function admin_dashboard_shortcode() {
        if (!(current_user_can(self::CAP_ADMIN) || current_user_can('manage_options'))) return '<div class="kc-panel">Admin access required.</div>';
        global $wpdb;
        $base=home_url('/admin-dashboard/');
        $section=isset($_GET['kc_admin_section'])?sanitize_key(wp_unslash($_GET['kc_admin_section'])):'dashboard';
        $allowed=['dashboard','volunteers','members','activities','inquiries','registrations','reports','reposting']; if(!in_array($section,$allowed,true)) $section='dashboard';
        $url=function($key) use($base){return esc_url(add_query_arg('kc_admin_section',$key,$base));};
        $v=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('volunteer_profiles')} WHERE status='active'");
        $m=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('team_members')} WHERE status='active'");
        $a=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('activities')}");
        $pa=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('activities')} WHERE status='pending'");
        $pr=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('registration_requests')} WHERE status='pending'");
        $qi=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('inquiries')}");
        $latest_activities=$wpdb->get_results("SELECT a.title,a.activity_date,a.status,a.people_reached,u.display_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} u ON u.ID=a.volunteer_user_id ORDER BY a.created_at DESC LIMIT 6");
        $latest_registrations=$wpdb->get_results("SELECT requested_name,requested_phone,status,created_at FROM {$this->table('registration_requests')} ORDER BY created_at DESC LIMIT 6");
        $team_performance=$wpdb->get_results("SELECT t.team_name,u.display_name,COUNT(DISTINCT m.id) members,COUNT(DISTINCT a.id) activities FROM {$this->table('teams')} t LEFT JOIN {$wpdb->users} u ON u.ID=t.volunteer_user_id LEFT JOIN {$this->table('team_members')} m ON m.team_id=t.id LEFT JOIN {$this->table('activities')} a ON a.volunteer_user_id=t.volunteer_user_id GROUP BY t.id,t.team_name,u.display_name ORDER BY members DESC,activities DESC LIMIT 6");
        $role_counts=['Administrators'=>(int)count(get_users(['role'=>'administrator','fields'=>'ID','number'=>9999])),'Volunteers'=>$v,'Team Members'=>$m];
        ob_start(); echo $this->notice_from_query(); ?>
        <div class="kc-ad-dashboard">
        <?php if($section==='dashboard'): ?>
          <section class="kc-ad-hero"><div><span class="kc-ad-eyebrow">SKT VIKAS · ADMIN PORTAL</span><h2>Admin Dashboard</h2><p>Welcome back, <?php echo esc_html(wp_get_current_user()->display_name); ?>. Here's what's happening on your platform.</p></div><a class="kc-button" href="<?php echo $url('reports'); ?>">View Reports →</a></section>
          <div class="kc-ad-stats"><a class="kc-ad-stat kc-ad-navy" href="<?php echo $url('volunteers'); ?>"><span>Total Volunteers</span><strong><?php echo number_format_i18n((int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('volunteer_profiles')}")); ?></strong><em><?php echo number_format_i18n($v); ?> Active</em></a><a class="kc-ad-stat kc-ad-green" href="<?php echo $url('volunteers'); ?>"><span>Active Volunteers</span><strong><?php echo number_format_i18n($v); ?></strong><em>Approved accounts</em></a><a class="kc-ad-stat kc-ad-purple" href="<?php echo $url('members'); ?>"><span>Total Team Members</span><strong><?php echo number_format_i18n((int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('team_members')}")); ?></strong><em><?php echo number_format_i18n($m); ?> Active</em></a><a class="kc-ad-stat kc-ad-orange" href="<?php echo $url('activities'); ?>"><span>Total Activities</span><strong><?php echo number_format_i18n($a); ?></strong><em><?php echo number_format_i18n($pa); ?> Pending</em></a><a class="kc-ad-stat kc-ad-teal" href="<?php echo $url('inquiries'); ?>"><span>Total Inquiries</span><strong><?php echo number_format_i18n($qi); ?></strong><em>Submitted inquiries</em></a></div>
          <section class="kc-ad-quick"><h3>Quick Actions</h3><div class="kc-ad-action-grid"><a href="<?php echo $url('registrations'); ?>"><span>✓</span><b>Review Registrations</b><em><?php echo number_format_i18n($pr); ?> pending</em></a><a href="<?php echo $url('activities'); ?>"><span>▤</span><b>Review Activities</b><em><?php echo number_format_i18n($pa); ?> pending</em></a><a href="<?php echo $url('volunteers'); ?>"><span>♙</span><b>Manage Volunteers</b><em>View all accounts</em></a><a href="<?php echo $url('members'); ?>"><span>♧</span><b>Manage Team Members</b><em><?php echo number_format_i18n($m); ?> active</em></a><a href="<?php echo $url('inquiries'); ?>"><span>✉</span><b>Team Member Inquiries</b><em><?php echo number_format_i18n($qi); ?> submitted</em></a><a href="<?php echo $url('reports'); ?>"><span>▥</span><b>View Reports</b><em>Organisation summary</em></a></div></section>
          <div class="kc-ad-dashboard-grid">
            <section class="kc-ad-panel kc-ad-recent"><h3>Recent Activity</h3><div class="kc-ad-list"><?php if($latest_activities): foreach($latest_activities as $item): ?><article><span class="kc-ad-list-icon">◷</span><div><b><?php echo esc_html($item->title); ?></b><small><?php echo esc_html($item->display_name?:'Volunteer'); ?> · <?php echo esc_html(mysql2date(get_option('date_format'),$item->activity_date)); ?></small></div><em class="kc-ad-pill is-<?php echo esc_attr(sanitize_html_class($item->status)); ?>"><?php echo esc_html(ucwords(str_replace('_',' ',$item->status))); ?></em></article><?php endforeach; else: ?><p class="kc-ad-empty">No activity submissions yet.</p><?php endif; ?></div><a class="kc-ad-panel-link" href="<?php echo $url('activities'); ?>">View all activities →</a></section>
            <section class="kc-ad-panel kc-ad-roles"><h3>Users by Role</h3><?php foreach($role_counts as $role_label=>$role_count): ?><div class="kc-ad-role-row"><span><?php echo esc_html($role_label); ?></span><b><?php echo number_format_i18n($role_count); ?></b></div><?php endforeach; ?><div class="kc-ad-role-row"><span>Pending Registrations</span><b><?php echo number_format_i18n($pr); ?></b></div></section>
            <section class="kc-ad-panel kc-ad-pending"><h3>Pending Approvals</h3><div class="kc-ad-pending-grid"><a href="<?php echo $url('activities'); ?>"><strong><?php echo number_format_i18n($pa); ?></strong><span>Activities</span></a><a href="<?php echo $url('registrations'); ?>"><strong><?php echo number_format_i18n($pr); ?></strong><span>Registrations</span></a></div></section>
            <section class="kc-ad-panel kc-ad-team-performance"><h3>Team Performance</h3><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Team</th><th>Volunteer</th><th>Members</th><th>Activities</th></tr></thead><tbody><?php if($team_performance): foreach($team_performance as $team_row): ?><tr><td><?php echo esc_html($team_row->team_name); ?></td><td><?php echo esc_html($team_row->display_name?:'—'); ?></td><td><?php echo number_format_i18n((int)$team_row->members); ?></td><td><?php echo number_format_i18n((int)$team_row->activities); ?></td></tr><?php endforeach; else: ?><tr><td colspan="4">No team data available.</td></tr><?php endif; ?></tbody></table></div></section>
            <section class="kc-ad-panel kc-ad-latest"><h3>Latest Registrations</h3><div class="kc-ad-list"><?php if($latest_registrations): foreach($latest_registrations as $reg): ?><article><span class="kc-ad-list-icon">♙</span><div><b><?php echo esc_html($reg->requested_name); ?></b><small><?php echo esc_html($reg->requested_phone?:'—'); ?> · <?php echo esc_html(mysql2date(get_option('date_format'),$reg->created_at)); ?></small></div><em class="kc-ad-pill is-<?php echo esc_attr(sanitize_html_class($reg->status)); ?>"><?php echo esc_html(ucfirst($reg->status)); ?></em></article><?php endforeach; else: ?><p class="kc-ad-empty">No registration requests found.</p><?php endif; ?></div><a class="kc-ad-panel-link" href="<?php echo $url('registrations'); ?>">View registrations →</a></section>
          </div>
          <?php echo $this->conversation_inbox_shortcode(); ?>
        <?php elseif($section==='volunteers'):
          $rows=$wpdb->get_results("SELECT p.*,u.display_name,u.user_email FROM {$this->table('volunteer_profiles')} p LEFT JOIN {$wpdb->users} u ON p.user_id=u.ID ORDER BY p.created_at DESC LIMIT 500"); ?>
          <section class="kc-vd-card"><h2>Manage Volunteers</h2><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Name</th><th>Email</th><th>Volunteer ID</th><th>Phone</th><th>Status</th><th>Joined</th></tr></thead><tbody><?php if($rows): foreach($rows as $r): ?><tr><td><?php echo esc_html($r->display_name?:'Unknown'); ?></td><td><?php echo esc_html($r->user_email); ?></td><td><?php echo esc_html($r->volunteer_code); ?></td><td><?php echo esc_html($r->phone?:'—'); ?></td><td><?php echo esc_html(ucfirst($r->status)); ?></td><td><?php echo esc_html(mysql2date(get_option('date_format'),$r->created_at)); ?></td></tr><?php endforeach; else: ?><tr><td colspan="6">No volunteers found.</td></tr><?php endif; ?></tbody></table></div></section>
        <?php elseif($section==='members'):
          $rows=$wpdb->get_results("SELECT m.*,t.team_name,u.display_name AS volunteer_name FROM {$this->table('team_members')} m LEFT JOIN {$this->table('teams')} t ON m.team_id=t.id LEFT JOIN {$wpdb->users} u ON t.volunteer_user_id=u.ID ORDER BY m.created_at DESC LIMIT 500");
          $teams=$wpdb->get_results("SELECT t.id,t.team_name,u.display_name AS volunteer_name FROM {$this->table('teams')} t LEFT JOIN {$wpdb->users} u ON t.volunteer_user_id=u.ID WHERE t.status='active' ORDER BY t.team_name ASC"); ?>
          <section class="kc-vd-card"><h2>Team Members – Manage Team Assignment</h2><p>Admin can transfer a member to another team or remove the current team assignment without deleting the member account.</p><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Name</th><th>Phone</th><th>Volunteer</th><th>Status</th><th>Change Team</th></tr></thead><tbody><?php if($rows): foreach($rows as $r): ?><tr><td><?php echo esc_html($r->full_name); ?></td><td><?php echo esc_html($r->phone?:'—'); ?></td><td><?php echo esc_html($r->volunteer_name?:'—'); ?></td><td><span class="kc-vd-status is-<?php echo esc_attr(sanitize_html_class($r->status)); ?>"><?php echo esc_html(ucfirst($r->status)); ?></span></td><td><form class="kc-admin-member-actions kc-admin-reassign-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_admin_reassign_member"><input type="hidden" name="member_id" value="<?php echo esc_attr($r->id); ?>"><?php echo wp_nonce_field('kc_admin_reassign_member','_wpnonce',true,false); ?><select name="team_id"><option value="0">Remove from team</option><?php foreach((array)$teams as $team): ?><option value="<?php echo esc_attr($team->id); ?>" <?php selected((int)$r->team_id,(int)$team->id); ?>><?php echo esc_html($team->volunteer_name?:$team->team_name); ?></option><?php endforeach; ?></select><button class="kc-button" type="submit">Save</button></form></td></tr><?php endforeach; else: ?><tr><td colspan="5">No members found.</td></tr><?php endif; ?></tbody></table></div></section>
        <?php elseif($section==='settings'):
          $ui=$this->get_plugin_ui_settings(); ?>
          <section class="kc-vd-card kc-plugin-settings"><h2>Plugin Settings – Appearance</h2><p>Control typography and colors used across the plugin's volunteer, team member and admin portal screens.</p><?php if(isset($_GET['kc_settings_saved'])): ?><div class="kc-notice">Settings saved successfully.</div><?php endif; ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_save_plugin_settings"><?php echo wp_nonce_field('kc_save_plugin_settings','_wpnonce',true,false); ?><div class="kc-settings-grid"><label>Font Family<select name="font_family"><?php foreach(['Fredoka','Arial','Roboto','Open Sans','Lato','Montserrat','Poppins','Inter'] as $font): ?><option value="<?php echo esc_attr($font); ?>" <?php selected($ui['font_family'],$font); ?>><?php echo esc_html($font); ?></option><?php endforeach; ?></select></label><label>Main Heading Size (px)<input type="number" name="heading_size" min="16" max="40" value="<?php echo esc_attr($ui['heading_size']); ?>"></label><label>Subheading Size (px)<input type="number" name="subheading_size" min="14" max="32" value="<?php echo esc_attr($ui['subheading_size']); ?>"></label><label>Body Text Size (px)<input type="number" name="text_size" min="12" max="24" value="<?php echo esc_attr($ui['text_size']); ?>"></label><label>Button Text Size (px)<input type="number" name="button_size" min="12" max="24" value="<?php echo esc_attr($ui['button_size']); ?>"></label><?php foreach(['heading_color'=>'Heading Color','text_color'=>'Text Color','primary_color'=>'Primary / Sidebar Color','button_color'=>'Button Background','button_text_color'=>'Button Text Color'] as $key=>$label): ?><label><?php echo esc_html($label); ?><input type="color" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($ui[$key]); ?>"></label><?php endforeach; ?></div><p><button class="kc-button" type="submit">Save Appearance Settings</button></p></form></section>
        <?php elseif($section==='activities'):
          $rows=$wpdb->get_results("SELECT a.*,vu.display_name AS volunteer_name, su.display_name AS submitter_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} vu ON a.volunteer_user_id=vu.ID LEFT JOIN {$wpdb->users} su ON a.submitted_by_user_id=su.ID ORDER BY a.created_at DESC LIMIT 300"); ?>
          <section class="kc-vd-card kc-admin-activity-reviews"><h2>Activity Reviews</h2><div class="kc-feed-list"><?php if($rows): foreach($rows as $r) echo $this->render_activity_review_card($r); else: ?><div class="kc-vd-empty">No activities found.</div><?php endif; ?></div></section><?php echo $this->conversation_inbox_shortcode(); ?>
        <?php elseif($section==='inquiries'):
          $rows=$wpdb->get_results("SELECT i.*,mu.display_name AS member_name,mu.ID AS member_user_id,vu.display_name AS volunteer_name FROM {$this->table('inquiries')} i LEFT JOIN {$wpdb->users} mu ON mu.ID=i.member_user_id LEFT JOIN {$wpdb->users} vu ON vu.ID=i.volunteer_user_id ORDER BY i.created_at DESC LIMIT 500"); ?>
          <section class="kc-vd-card kc-admin-inquiry-feed"><div class="kc-vd-card-heading"><span class="kc-vd-heading-icon">✉</span><h2>Team Member Inquiry Feed</h2></div>
            <?php if($rows): foreach($rows as $r): ?>
              <?php echo $this->render_inquiry_feed_post($r); ?>
            <?php endforeach; else: ?><div class="kc-vd-empty">No inquiries have been submitted yet.</div><?php endif; ?>
          </section>
        <?php elseif($section==='registrations'):
          $rows=$wpdb->get_results("SELECT r.*,u.user_email FROM {$this->table('registration_requests')} r LEFT JOIN {$wpdb->users} u ON r.user_id=u.ID ORDER BY r.created_at DESC LIMIT 300"); ?>
          <section class="kc-vd-card"><h2>Volunteer Registration Requests</h2><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Name</th><th>Email</th><th>Phone</th><th>Submitted</th><th>Status / Decision</th></tr></thead><tbody><?php if($rows): foreach($rows as $r): ?><tr><td><?php echo esc_html($r->requested_name); ?></td><td><?php echo esc_html($r->user_email); ?></td><td><?php echo esc_html($r->requested_phone); ?></td><td><?php echo esc_html(mysql2date(get_option('date_format'),$r->created_at)); ?></td><td><?php if($r->status==='pending'): ?><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><input type="hidden" name="action" value="kc_update_registration"><input type="hidden" name="request_id" value="<?php echo esc_attr($r->id); ?>"><?php echo $this->form_nonce('kc_update_registration'); ?><button class="kc-button" name="status" value="approved">Approve</button> <button class="kc-button kc-button-muted" name="status" value="rejected">Reject</button></form><?php else: echo esc_html(ucfirst($r->status)); endif; ?></td></tr><?php endforeach; else: ?><tr><td colspan="5">No registration requests found.</td></tr><?php endif; ?></tbody></table></div></section>
        <?php elseif($section==='reposting'): ?>
          <?php echo $this->reposting_shortcode(false); ?>
        <?php else:
          // Render the bundled Sharkaghat AC-35 boundary locally. This avoids CDN and JS loading failures.
          $sarkaghat_geojson_path=plugin_dir_path(__FILE__).'assets/sarkaghat-ac35.geojson';
          $sarkaghat_map_svg='';
          if(is_readable($sarkaghat_geojson_path)){
              $geojson=json_decode(file_get_contents($sarkaghat_geojson_path),true);
              $all_rings=[]; $all_points=[];
              foreach(($geojson['features']??[]) as $feature){
                  $geometry=$feature['geometry']??[]; $type=$geometry['type']??''; $coordinates=$geometry['coordinates']??[];
                  $polygons=$type==='Polygon'?[$coordinates]:($type==='MultiPolygon'?$coordinates:[]);
                  foreach($polygons as $polygon){foreach($polygon as $ring){if(!is_array($ring)||count($ring)<4)continue;$all_rings[]=$ring;foreach($ring as $point){if(isset($point[0],$point[1]))$all_points[]=[(float)$point[0],(float)$point[1]];}}}
              }
              if($all_points){
                  $xs=array_column($all_points,0);$ys=array_column($all_points,1);$min_x=min($xs);$max_x=max($xs);$min_y=min($ys);$max_y=max($ys);$dx=max(.000001,$max_x-$min_x);$dy=max(.000001,$max_y-$min_y);$pad=18;$vw=640;$vh=280;$scale=min(($vw-2*$pad)/$dx,($vh-2*$pad)/$dy);
                  $draw_w=$dx*$scale;$draw_h=$dy*$scale;$offset_x=($vw-$draw_w)/2;$offset_y=($vh-$draw_h)/2;$paths=[];foreach($all_rings as $ring){$coords=[];foreach($ring as $point){$x=$offset_x+(((float)$point[0]-$min_x)*$scale);$y=$vh-$offset_y-(((float)$point[1]-$min_y)*$scale);$coords[]=round($x,2).','.round($y,2);}if($coords)$paths[]='M'.implode(' L',$coords).' Z';}
                  if($paths)$sarkaghat_map_svg='<svg viewBox="0 0 640 280" role="img" aria-label="Sharkaghat Assembly Constituency boundary" xmlns="http://www.w3.org/2000/svg"><rect width="640" height="280" rx="12" fill="#f4f8ff"/><path d="'.esc_attr(implode(' ',$paths)).'" fill="#60a5fa" fill-opacity=".32" stroke="#1769d2" stroke-width="2.5" stroke-linejoin="round"/><text x="320" y="258" text-anchor="middle" fill="#29486d" font-size="13" font-weight="700">SHARKAGHAT ASSEMBLY CONSTITUENCY · AC 35</text></svg>';
              }
          }
          $date_filter=isset($_GET['kc_date_filter'])?sanitize_key(wp_unslash($_GET['kc_date_filter'])):'all';
          if(!in_array($date_filter,['all','7d','30d','90d','this_month'],true))$date_filter='all';
          $report_start='';$report_end=current_time('Y-m-d');
          if($date_filter==='7d')$report_start=wp_date('Y-m-d',current_time('timestamp',true)-6*DAY_IN_SECONDS);
          elseif($date_filter==='30d')$report_start=wp_date('Y-m-d',current_time('timestamp',true)-29*DAY_IN_SECONDS);
          elseif($date_filter==='90d')$report_start=wp_date('Y-m-d',current_time('timestamp',true)-89*DAY_IN_SECONDS);
          elseif($date_filter==='this_month')$report_start=wp_date('Y-m-01',current_time('timestamp',true));
          else $report_end='';
          $report_status='';
          $panchayat_filter=isset($_GET['kc_panchayat_filter'])?absint($_GET['kc_panchayat_filter']):0;
          $village_filter=isset($_GET['kc_village_filter'])?absint($_GET['kc_village_filter']):0;
          $volunteer_scope_sql='1=1';$member_scope_sql='1=1';$activity_scope_sql='1=1';$activity_date_scope_sql='';if($report_start)$activity_date_scope_sql.=" AND a.activity_date >= '".esc_sql($report_start)."'";if($report_end)$activity_date_scope_sql.=" AND a.activity_date <= '".esc_sql($report_end)."'";
          // Resolve every descendant below the selected Panchayat so filtering works
          // with both direct Village children and deeper Tehsil/Panchayat hierarchies.
          $panchayat_descendant_ids=[];$panchayat_filter_group_ids=$panchayat_filter?[(int)$panchayat_filter]:[];
          if($panchayat_filter){
              // Treat duplicate Panchayat records with the same normalized name as one filter choice.
              $selected_panchayat_name=$wpdb->get_var($wpdb->prepare("SELECT LOWER(TRIM(name)) FROM ".$this->table('locations')." WHERE id=%d",$panchayat_filter));
              if($selected_panchayat_name){$matching_panchayat_ids=$wpdb->get_col($wpdb->prepare("SELECT id FROM ".$this->table('locations')." WHERE LOWER(TRIM(name))=%s AND location_type IN ('panchayat','gram_panchayat','gram_panchayat_area')",$selected_panchayat_name));if($matching_panchayat_ids)$panchayat_filter_group_ids=array_values(array_unique(array_map('intval',$matching_panchayat_ids)));}
              $frontier=$panchayat_filter_group_ids;$seen=[];
              for($depth=0;$depth<6 && $frontier;$depth++){
                  $frontier=array_values(array_diff(array_unique(array_map('intval',$frontier)),array_keys($seen)));
                  if(!$frontier)break;
                  foreach($frontier as $fid)$seen[$fid]=true;
                  $children=$wpdb->get_col("SELECT id FROM ".$this->table('locations')." WHERE parent_id IN (".implode(',',array_map('intval',$frontier)).")");
                  $frontier=array_map('intval',(array)$children);
              }
              $panchayat_descendant_ids=array_values(array_diff(array_keys($seen),[$panchayat_filter]));
              $desc_sql=$panchayat_descendant_ids?implode(',',array_map('intval',$panchayat_descendant_ids)):'0';
              $panchayat_group_sql=implode(',',array_map('intval',$panchayat_filter_group_ids));
              $volunteer_scope_sql.=' AND (p.panchayat_id IN ('.$panchayat_group_sql.') OR p.location_id IN ('.$panchayat_group_sql.') OR p.village_id IN ('.$desc_sql.') OR p.location_id IN ('.$desc_sql.'))';
              $member_scope_sql.=' AND (m.panchayat_id IN ('.$panchayat_group_sql.') OR m.location_id IN ('.$panchayat_group_sql.') OR m.village_id IN ('.$desc_sql.') OR m.location_id IN ('.$desc_sql.'))';
              $activity_scope_sql.=' AND a.location_id IN ('.$panchayat_group_sql.($panchayat_descendant_ids?','.implode(',',array_map('intval',$panchayat_descendant_ids)):'').')';
          }
          if($village_filter){$volunteer_scope_sql.=' AND (p.village_id='.$village_filter.' OR p.location_id='.$village_filter.')';$member_scope_sql.=' AND (m.village_id='.$village_filter.' OR m.location_id='.$village_filter.')';$activity_scope_sql.=' AND a.location_id='.$village_filter;}
          $panchayat_options=$wpdb->get_results("SELECT MIN(id) id,MIN(name) name FROM {$this->table('locations')} WHERE location_type IN ('panchayat','gram_panchayat','gram_panchayat_area') AND TRIM(name)<>'' GROUP BY LOWER(TRIM(name)) ORDER BY name ASC");
          $village_options=$wpdb->get_results("SELECT id,name,parent_id FROM {$this->table('locations')} WHERE location_type IN ('village','gram','revenue_village','mauza') ORDER BY name ASC");
          // Resolve each Village's nearest Panchayat ancestor for the dependent filter.
          $location_parent_rows=$wpdb->get_results("SELECT id,parent_id,location_type FROM {$this->table('locations')}");$location_parent_map=[];
          foreach((array)$location_parent_rows as $lr)$location_parent_map[(int)$lr->id]=['parent'=>(int)$lr->parent_id,'type'=>strtolower((string)$lr->location_type)];
          foreach((array)$village_options as $vo){$parent=(int)$vo->parent_id;$guard=0;$vo->panchayat_id=0;while($parent && isset($location_parent_map[$parent]) && $guard++<10){$pt=$location_parent_map[$parent]['type'];if(in_array($pt,['panchayat','gram_panchayat','gram_panchayat_area'],true)){$vo->panchayat_id=$parent;break;}$parent=$location_parent_map[$parent]['parent'];}}
          $where=['1=1',$activity_scope_sql]; $params=[];
          if($report_start && preg_match('/^\d{4}-\d{2}-\d{2}$/',$report_start)){$where[]='activity_date >= %s';$params[]=$report_start;}
          if($report_end && preg_match('/^\d{4}-\d{2}-\d{2}$/',$report_end)){$where[]='activity_date <= %s';$params[]=$report_end;}
          if($report_status){$where[]='status = %s';$params[]=$report_status;}
          // Performance chart presets use real activity records for yesterday, 7, 30 and 90 days.
          $performance_periods=[];
          $today=current_time('Y-m-d');
          foreach(['yesterday'=>1,'7d'=>7,'30d'=>30,'90d'=>90] as $period_key=>$days){
              $tz=wp_timezone(); $from_date=new DateTimeImmutable($today,$tz);
              $from=$period_key==='yesterday'?$from_date->modify('-1 day')->format('Y-m-d'):$from_date->modify('-'.($days-1).' days')->format('Y-m-d');
              $to=$period_key==='yesterday'?$from:$today;
              $performance_periods[$period_key]=$wpdb->get_results($wpdb->prepare("SELECT activity_date,CASE WHEN status IN ('approved','completed') THEN 'completed' ELSE status END AS status,COUNT(*) total FROM {$this->table('activities')} WHERE activity_date BETWEEN %s AND %s AND status IN ('approved','completed','in_progress','pending','rejected') GROUP BY activity_date,CASE WHEN status IN ('approved','completed') THEN 'completed' ELSE status END ORDER BY activity_date ASC",$from,$to));
          }
          $activity_sql="SELECT status,COUNT(*) total FROM {$this->table('activities')} a WHERE ".implode(' AND ',$where)." GROUP BY status";
          $activity_rows=$params?$wpdb->get_results($wpdb->prepare($activity_sql,$params)):$wpdb->get_results($activity_sql);
          $activity_map=[]; foreach((array)$activity_rows as $r){$activity_map[$r->status]=(int)$r->total;}
          $activity_total=array_sum($activity_map); $completed=(int)($activity_map['completed']??$activity_map['approved']??0); $pending=(int)($activity_map['pending']??0); $inprogress=(int)($activity_map['in_progress']??0); $cancelled=(int)($activity_map['cancelled']??0);
          $vtotal=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('volunteer_profiles')}"); $vactive=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('volunteer_profiles')} WHERE status='active'");
          $mtotal=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('team_members')}"); $mactive=(int)$wpdb->get_var("SELECT COUNT(*) FROM {$this->table('team_members')} WHERE status='active'"); $voting_total=(int)$wpdb->get_var("SELECT COALESCE(SUM(voting_members),0) FROM {$this->table('team_members')}");
          $groups=[['Activity Status',$activity_rows],['Registration Status',$wpdb->get_results("SELECT status,COUNT(*) total FROM {$this->table('registration_requests')} GROUP BY status")],['Volunteer Status',$wpdb->get_results("SELECT status,COUNT(*) total FROM {$this->table('volunteer_profiles')} GROUP BY status")],['Team Member Status',$wpdb->get_results("SELECT status,COUNT(*) total FROM {$this->table('team_members')} GROUP BY status")]];
          // Aggregate location data from the existing location hierarchy; no demo data is used.
          $location_table=$this->table('locations');
          $vol_location_rows=$wpdb->get_results("SELECT l.id,l.name,l.location_type,COUNT(v.id) total FROM {$location_table} l LEFT JOIN {$this->table('volunteer_profiles')} v ON v.location_id=l.id GROUP BY l.id,l.name,l.location_type ORDER BY total DESC,l.name ASC LIMIT 20");
          $member_location_rows=$wpdb->get_results("SELECT l.id,l.name,l.location_type,COUNT(m.id) total FROM {$location_table} l LEFT JOIN {$this->table('team_members')} m ON m.location_id=l.id GROUP BY l.id,l.name,l.location_type ORDER BY total DESC,l.name ASC LIMIT 20");
          $activity_location_rows=$wpdb->get_results("SELECT l.id,l.name,l.location_type,COUNT(a.id) total FROM {$location_table} l LEFT JOIN {$this->table('activities')} a ON a.location_id=l.id GROUP BY l.id,l.name,l.location_type ORDER BY total DESC,l.name ASC LIMIT 20");
          $location_scope="1=1";$location_scope_args=[];
          if($panchayat_filter){$scope_ids=array_merge([$panchayat_filter],$panchayat_descendant_ids);$location_scope.=" AND l.id IN (".implode(',',array_map('intval',$scope_ids)).")";}
          if($village_filter){$location_scope.=" AND l.id=%d";$location_scope_args[]=$village_filter;}
          $panchayat_sql="SELECT MIN(l.id) id,MIN(l.name) name,'panchayat' location_type,COUNT(DISTINCT v.id) volunteers,COUNT(DISTINCT m.id) members,ROUND(100.0*(COUNT(DISTINCT CASE WHEN v.status='active' THEN v.id END)+COUNT(DISTINCT CASE WHEN m.status='active' THEN m.id END))/NULLIF(COUNT(DISTINCT v.id)+COUNT(DISTINCT m.id),0),1) participation_rate FROM {$location_table} l LEFT JOIN {$location_table} vl ON vl.parent_id=l.id AND vl.location_type IN ('village','gram','revenue_village','mauza') LEFT JOIN {$this->table('volunteer_profiles')} v ON (v.panchayat_id=l.id OR (v.panchayat_id IS NULL AND (v.village_id=vl.id OR v.location_id=vl.id))) LEFT JOIN {$this->table('team_members')} m ON (m.panchayat_id=l.id OR (m.panchayat_id IS NULL AND (m.village_id=vl.id OR m.location_id=vl.id))) WHERE l.location_type IN ('panchayat','gram_panchayat','gram_panchayat_area') AND {$location_scope} GROUP BY LOWER(TRIM(l.name)) ORDER BY name ASC LIMIT 200";
          $panchayat_summary=$location_scope_args?$wpdb->get_results($wpdb->prepare($panchayat_sql,$location_scope_args)):$wpdb->get_results($panchayat_sql);
          $village_sql="SELECT MIN(l.id) id,MIN(l.name) name,MIN(p.name) parent_name,COUNT(DISTINCT v.id) volunteers,COUNT(DISTINCT m.id) members,COALESCE(MAX(vm.voting_members),0) voting_members,(COUNT(DISTINCT v.id)+COUNT(DISTINCT m.id)+COALESCE(MAX(vm.voting_members),0)) total_people,ROUND(100.0*(COUNT(DISTINCT CASE WHEN v.status='active' THEN v.id END)+COUNT(DISTINCT CASE WHEN m.status='active' THEN m.id END))/NULLIF(COUNT(DISTINCT v.id)+COUNT(DISTINCT m.id),0),1) participation_rate FROM {$location_table} l LEFT JOIN {$location_table} p ON p.id=l.parent_id LEFT JOIN {$this->table('volunteer_profiles')} v ON (v.village_id=l.id OR v.location_id=l.id) LEFT JOIN {$this->table('team_members')} m ON (m.village_id=l.id OR m.location_id=l.id) LEFT JOIN (SELECT LOWER(TRIM(l2.name)) village_key,COALESCE(SUM(m2.voting_members),0) voting_members FROM {$location_table} l2 LEFT JOIN {$this->table('team_members')} m2 ON (m2.village_id=l2.id OR m2.location_id=l2.id) WHERE l2.location_type IN ('village','gram','revenue_village','mauza') GROUP BY LOWER(TRIM(l2.name))) vm ON vm.village_key=LOWER(TRIM(l.name)) WHERE l.location_type IN ('village','gram','revenue_village','mauza') AND {$location_scope} GROUP BY LOWER(TRIM(l.name)) ORDER BY name ASC LIMIT 300";
          $village_summary=$location_scope_args?$wpdb->get_results($wpdb->prepare($village_sql,$location_scope_args)):$wpdb->get_results($village_sql);
          $performance_json=[];foreach($performance_periods as $period=>$rows){$performance_json[$period]=array_map(function($r){return ['date'=>$r->activity_date,'status'=>$r->status,'count'=>(int)$r->total];},(array)$rows);}
          ?>
          <section class="kc-vd-card kc-report-dashboard"><div class="kc-report-title-filters"><header class="kc-report-head"><div><span class="kc-ad-eyebrow">SKT VIKAS · ANALYTICS &amp; INSIGHTS</span><h2>Reports</h2><p>Track progress, measure performance, and get insights</p></div></header><form class="kc-report-filters" method="get"><input type="hidden" name="kc_admin_section" value="reports"><label>Date Filter<select name="kc_date_filter"><option value="all" <?php selected($date_filter,'all'); ?>>All Time</option><option value="7d" <?php selected($date_filter,'7d'); ?>>Last 7 Days</option><option value="30d" <?php selected($date_filter,'30d'); ?>>Last 30 Days</option><option value="90d" <?php selected($date_filter,'90d'); ?>>Last 90 Days</option><option value="this_month" <?php selected($date_filter,'this_month'); ?>>This Month</option></select></label><label>Panchayat Filter<select name="kc_panchayat_filter"><option value="0">All Panchayats</option><?php foreach((array)$panchayat_options as $opt): ?><option value="<?php echo (int)$opt->id; ?>" <?php selected($panchayat_filter,(int)$opt->id); ?>><?php echo esc_html($opt->name); ?></option><?php endforeach; ?></select></label><label>Village Filter<select name="kc_village_filter"><option value="0">All Villages</option><?php foreach((array)$village_options as $opt): ?><option value="<?php echo (int)$opt->id; ?>" data-parent="<?php echo (int)($opt->panchayat_id??$opt->parent_id); ?>" <?php selected($village_filter,(int)$opt->id); ?>><?php echo esc_html($opt->name); ?></option><?php endforeach; ?></select></label><button class="kc-button kc-button-muted" type="button" data-download-report>Download Report</button></form></div>
          <div class="kc-report-grid kc-report-three-col">
            <section class="kc-report-panel kc-report-performance"><h3>Activity Performance</h3><div class="kc-report-periods" role="group" aria-label="Activity performance period"><button type="button" class="is-active" data-period="yesterday">Yesterday</button><button type="button" data-period="7d">7D</button><button type="button" data-period="30d">30D</button><button type="button" data-period="90d">90D</button></div><div class="kc-report-performance-chart" data-performance-chart data-series="<?php echo esc_attr(wp_json_encode($performance_json)); ?>"><p class="kc-report-chart-empty">Loading activity chart…</p></div></section>
            <section class="kc-report-panel"><h3>Status Distribution</h3><?php $pie_values=['completed'=>(int)(($activity_map['completed']??0)+($activity_map['approved']??0)),'in_progress'=>(int)($activity_map['in_progress']??0),'pending'=>(int)($activity_map['pending']??0),'rejected'=>(int)($activity_map['rejected']??0)]; $pie_colors=['completed'=>'#2994ed','in_progress'=>'#36bd85','pending'=>'#f59e0b','rejected'=>'#e05252']; $pie_start=0; $pie_stops=[]; foreach($pie_values as $pk=>$pv){$pie_end=$pie_start+($activity_total?($pv/$activity_total*100):0);$pie_stops[]=$pie_colors[$pk].' '.$pie_start.'% '.$pie_end.'%';$pie_start=$pie_end;} ?><div class="kc-report-pie-layout"><div class="kc-report-pie" style="background:conic-gradient(<?php echo esc_attr(implode(',',$pie_stops)); ?>)"><span><strong><?php echo number_format_i18n($activity_total); ?></strong><small>Total</small></span></div><div class="kc-report-status-list"><?php foreach(['completed'=>'Completed','in_progress'=>'In Progress','pending'=>'Pending','rejected'=>'Rejected'] as $st=>$label): $n=$pie_values[$st]; ?><div><span class="kc-report-dot" style="background:<?php echo esc_attr($pie_colors[$st]); ?>"></span><span><?php echo esc_html($label); ?></span><b><?php echo number_format_i18n($n); ?><?php echo $activity_total?' · '.esc_html(round($n/$activity_total*100,1)).'%':''; ?></b></div><?php endforeach; ?></div></div></section>
            <?php
          // Traverse every child level below the canonical Sharkaghat assembly node.
          $assembly_ids=array_map('intval',(array)$wpdb->get_col("SELECT id FROM {$location_table} WHERE LOWER(REPLACE(REPLACE(REPLACE(TRIM(name),' ',''),'-',''),'.','')) IN ('sarkaghat','sharkaghat','sharakaghat')"));
          $sarkaghat_tehsil_ids=[];$sarkaghat_panchayat_ids=[];$sarkaghat_village_ids=[];$frontier=$assembly_ids;$visited=[];
          $type_sets=['tehsil'=>['tehsil','sub_district','tehsil_circle'],'panchayat'=>['panchayat','gram_panchayat','gram_panchayat_area'],'village'=>['village','gram','revenue_village','mauza']];
          for($depth=0;$depth<5 && $frontier;$depth++){
              $frontier=array_values(array_diff(array_unique(array_map('intval',$frontier)),array_keys($visited)));if(!$frontier)break;
              foreach($frontier as $fid)$visited[$fid]=true;
              $children=$wpdb->get_results("SELECT id,parent_id,location_type FROM {$location_table} WHERE parent_id IN (".implode(',',array_map('intval',$frontier)).")");$next=[];
              foreach((array)$children as $child){$cid=(int)$child->id;$type=strtolower((string)$child->location_type);$next[]=$cid;if(in_array($type,$type_sets['tehsil'],true))$sarkaghat_tehsil_ids[$cid]=true;elseif(in_array($type,$type_sets['panchayat'],true))$sarkaghat_panchayat_ids[$cid]=true;elseif(in_array($type,$type_sets['village'],true))$sarkaghat_village_ids[$cid]=true;}
              $frontier=$next;
          }
          // Count distinct displayed locations, not database IDs: duplicate rows with
          // the same name and same parent must not inflate the overview totals.
          $sarkaghat_tehsil_keys=[];$sarkaghat_panchayat_keys=[];$sarkaghat_village_keys=[];
          $count_ids=array_unique(array_merge(array_keys($sarkaghat_tehsil_ids),array_keys($sarkaghat_panchayat_ids),array_keys($sarkaghat_village_ids)));
          $count_rows=$count_ids?$wpdb->get_results("SELECT id,name,parent_id,location_type FROM {$location_table} WHERE id IN (".implode(',',array_map('intval',$count_ids)).")"):[];
          $count_lookup=[];foreach((array)$count_rows as $cr)$count_lookup[(int)$cr->id]=$cr;
          foreach($count_lookup as $cr){$nm=strtolower(trim(preg_replace('/\s+/',' ',$cr->name)));$pid=(int)$cr->parent_id;$parent_name=isset($count_lookup[$pid])?strtolower(trim(preg_replace('/\s+/',' ',$count_lookup[$pid]->name))):'';$typ=strtolower($cr->location_type);
              if(isset($sarkaghat_tehsil_ids[(int)$cr->id]))$sarkaghat_tehsil_keys[$nm]=true;
              elseif(isset($sarkaghat_panchayat_ids[(int)$cr->id]))$sarkaghat_panchayat_keys[$parent_name.'|'.$nm]=true;
              elseif(isset($sarkaghat_village_ids[(int)$cr->id]))$sarkaghat_village_keys[$parent_name.'|'.$nm]=true;
          }
          $sarkaghat_tehsil_count=count($sarkaghat_tehsil_keys);$sarkaghat_panchayat_count=is_array($panchayat_summary)?count($panchayat_summary):0;$sarkaghat_village_count=is_array($village_summary)?count($village_summary):0;
          ?>
          <section class="kc-report-panel kc-report-location-mini"><h3>Location Overview — Sharkaghat</h3><div class="kc-report-location-overview"><div class="kc-report-sarkaghat-map" aria-label="Himachal Pradesh map with Sarkaghat constituency highlighted"><img src="<?php echo esc_url(plugins_url('assets/himachal-pradesh-sarkaghat.svg',__FILE__)); ?>" alt="Himachal Pradesh map with Sarkaghat constituency highlighted" loading="lazy"></div><div class="kc-report-location-counts"><article><strong><?php echo number_format_i18n($sarkaghat_tehsil_count); ?></strong><span>Tehsils</span></article><article><strong><?php echo number_format_i18n($sarkaghat_panchayat_count); ?></strong><span>Panchayats</span></article><article><strong><?php echo number_format_i18n($sarkaghat_village_count); ?></strong><span>Villages</span></article></div></div></section>
          </div>
          <section class="kc-report-panel kc-report-geography-reports"><h3>Panchayat-wise &amp; Village-wise Reports</h3><div class="kc-report-geography-grid"><div><h4>Panchayat-wise Report</h4><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Panchayat</th><th>Volunteers</th><th>Team Members</th><th>Participation Rate</th></tr></thead><tbody><?php if($panchayat_summary):foreach($panchayat_summary as $r): ?><tr><td data-label="Panchayat"><?php echo esc_html($r->name); ?></td><td data-label="Volunteers"><?php echo number_format_i18n((int)$r->volunteers); ?></td><td data-label="Team Members"><?php echo number_format_i18n((int)$r->members); ?></td><td data-label="Participation Rate"><?php echo isset($r->participation_rate)?number_format_i18n((float)$r->participation_rate,1).'%':'0%'; ?></td></tr><?php endforeach;else: ?><tr><td colspan="4">No Panchayat location records found.</td></tr><?php endif; ?></tbody></table></div></div><div><h4>Village-wise Report</h4><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>Village</th><th>Volunteers</th><th>Team Members</th><th>Voting Members</th><th>Total People</th></tr></thead><tbody><?php if($village_summary):foreach($village_summary as $r): ?><tr><td data-label="Village"><?php echo esc_html($r->name); ?></td><td data-label="Volunteers"><?php echo number_format_i18n((int)$r->volunteers); ?></td><td data-label="Team Members"><?php echo number_format_i18n((int)$r->members); ?></td><td data-label="Voting Members"><?php echo number_format_i18n((int)$r->voting_members); ?></td><td data-label="Total People"><?php echo number_format_i18n((int)$r->total_people); ?></td></tr><?php endforeach;else: ?><tr><td colspan="5">No Village location records found.</td></tr><?php endif; ?></tbody></table></div></div></div></section>
          <script>(function(){var root=document.querySelector('.kc-report-dashboard');if(!root||root.dataset.performanceReady)return;root.dataset.performanceReady='1';var chart=root.querySelector('[data-performance-chart]'),buttons=root.querySelectorAll('[data-period]');if(!chart)return;var data={};try{data=JSON.parse(chart.getAttribute('data-series')||'{}')}catch(e){}var states=['completed','in_progress','pending','rejected'],labels={completed:'Completed',in_progress:'In Progress',pending:'Pending',rejected:'Rejected'},colors={completed:'#2994ed',in_progress:'#36bd85',pending:'#f59e0b',rejected:'#e05252'};function draw(key){var rows=data[key]||[];buttons.forEach(function(b){b.classList.toggle('is-active',b.dataset.period===key)});var totals={completed:0,in_progress:0,pending:0,rejected:0};rows.forEach(function(r){var st=String(r.status||'').toLowerCase();if(st==='approved')st='completed';if(Object.prototype.hasOwnProperty.call(totals,st))totals[st]+=Number(r.count)||0;});var maxValue=Math.max(20,...states.map(function(st){return totals[st]})),max=Math.ceil(maxValue/5)*5,w=640,h=260,left=48,right=16,top=16,bottom=48,iw=w-left-right,ih=h-top-bottom,step=iw/4,bar=step*.52;var svg='<svg viewBox="0 0 '+w+' '+h+'" role="img" aria-label="Activity Performance bar chart" style="width:100%;height:auto">';for(var tick=0;tick<=max;tick+=5){var y=top+ih-(tick/max*ih);svg+='<line x1="'+left+'" y1="'+y+'" x2="'+(w-right)+'" y2="'+y+'" stroke="#e6edf5"/><text x="'+(left-10)+'" y="'+(y+4)+'" text-anchor="end" fill="#60738b" font-size="12">'+tick+'</text>';}states.forEach(function(st,i){var val=totals[st],x=left+step*i+(step-bar)/2,bh=val/max*ih,y=top+ih-bh;svg+='<rect x="'+x+'" y="'+y+'" width="'+bar+'" height="'+Math.max(0,bh)+'" rx="5" fill="'+colors[st]+'"/><text x="'+(x+bar/2)+'" y="'+Math.max(top+12,y-7)+'" text-anchor="middle" fill="#24364b" font-size="12" font-weight="700">'+val+'</text><text x="'+(left+step*i+step/2)+'" y="'+(h-15)+'" text-anchor="middle" fill="#52657a" font-size="11">'+labels[st]+'</text>'});svg+='</svg>';if(!rows.length){svg='<p class="kc-report-chart-empty">No activities recorded for this period.</p>'+svg;}chart.innerHTML=svg;}buttons.forEach(function(b){b.addEventListener('click',function(){draw(b.dataset.period)})});draw('7d')})();</script>

          <?php
          $detail_vols=$wpdb->get_results("SELECT p.id,p.user_id,p.phone,p.status,p.created_at,u.display_name,u.user_email,(SELECT MAX(a.activity_date) FROM {$this->table('activities')} a WHERE a.volunteer_user_id=p.user_id) last_activity,pl.name panchayat_name,vl.name village_name,COALESCE(vl.name,pl.name,tl.name,l.name) location_name FROM {$this->table('volunteer_profiles')} p LEFT JOIN {$wpdb->users} u ON p.user_id=u.ID LEFT JOIN {$location_table} l ON p.location_id=l.id LEFT JOIN {$location_table} tl ON p.tehsil_id=tl.id LEFT JOIN {$location_table} pl ON p.panchayat_id=pl.id LEFT JOIN {$location_table} vl ON p.village_id=vl.id WHERE {$volunteer_scope_sql} ORDER BY p.created_at DESC LIMIT 500");
          $detail_members=$wpdb->get_results("SELECT m.id,m.user_id,m.full_name,m.phone,m.status,m.created_at,m.email,m.voting_members,m.family_members,(SELECT MAX(a.activity_date) FROM {$this->table('activities')} a WHERE a.submitted_by_user_id=m.user_id OR a.team_member_id=m.id) last_activity,pl.name panchayat_name,vl.name village_name,COALESCE(vl.name,pl.name,tl.name,l.name) location_name FROM {$this->table('team_members')} m LEFT JOIN {$location_table} l ON m.location_id=l.id LEFT JOIN {$location_table} tl ON m.tehsil_id=tl.id LEFT JOIN {$location_table} pl ON m.panchayat_id=pl.id LEFT JOIN {$location_table} vl ON m.village_id=vl.id WHERE {$member_scope_sql} ORDER BY m.created_at DESC LIMIT 500");
          $detail_activities=$wpdb->get_results("SELECT a.id,a.title,a.category,a.activity_date,a.status,a.visibility,a.people_reached,u.display_name,l.name location_name FROM {$this->table('activities')} a LEFT JOIN {$wpdb->users} u ON a.volunteer_user_id=u.ID LEFT JOIN {$location_table} l ON a.location_id=l.id WHERE {$activity_scope_sql}{$activity_date_scope_sql} ORDER BY a.activity_date DESC,a.id DESC LIMIT 500");
          $panchayat_rows=$wpdb->get_results("SELECT MIN(l.id) id,l.name,COUNT(DISTINCT v.id) volunteers,COUNT(DISTINCT m.id) members,ROUND(100.0*(COUNT(DISTINCT CASE WHEN v.status='active' THEN v.id END)+COUNT(DISTINCT CASE WHEN m.status='active' THEN m.id END))/NULLIF(COUNT(DISTINCT v.id)+COUNT(DISTINCT m.id),0),1) participation_rate FROM {$location_table} l LEFT JOIN {$location_table} vl ON vl.parent_id=l.id AND vl.location_type IN ('village','gram') LEFT JOIN {$this->table('volunteer_profiles')} v ON (v.panchayat_id=l.id OR (v.panchayat_id IS NULL AND (v.village_id=vl.id OR v.location_id=vl.id))) LEFT JOIN {$this->table('team_members')} m ON (m.panchayat_id=l.id OR (m.panchayat_id IS NULL AND (m.village_id=vl.id OR m.location_id=vl.id))) WHERE l.location_type IN ('panchayat','gram_panchayat') GROUP BY LOWER(TRIM(l.name)) ORDER BY volunteers DESC,l.name ASC LIMIT 100");
          $village_rows=$village_summary; ?>
          <section class="kc-report-panel kc-report-detailed"><div class="kc-report-detail-head"><h3>Detailed Reports</h3></div><input type="search" class="kc-report-search" placeholder="Search by name, phone or location" aria-label="Search detailed reports">
          <div class="kc-report-tabs" role="tablist" aria-label="Detailed report categories"><button type="button" class="is-active" role="tab" aria-selected="true" data-report-tab="volunteers">Volunteers</button><button type="button" role="tab" aria-selected="false" data-report-tab="members">Team Members</button><button type="button" role="tab" aria-selected="false" data-report-tab="activities">Activities</button><button type="button" role="tab" aria-selected="false" data-report-tab="panchayat">Panchayat</button><button type="button" role="tab" aria-selected="false" data-report-tab="village">Village</button></div>
          <div class="kc-report-tab-panel is-active" data-report-panel="volunteers"><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>#</th><th>Name</th><th>Mobile No.</th><th>Panchayat</th><th>Village</th><th>Status</th><th>Last Activity</th></tr></thead><tbody><?php if($detail_vols):$i=0;foreach($detail_vols as $r):$i++; ?><tr><td><?php echo $i; ?></td><td><?php echo esc_html($r->display_name?:'—'); ?></td><td><?php echo esc_html($r->phone?:'—'); ?></td><td><?php echo esc_html($r->panchayat_name?:'—'); ?></td><td><?php echo esc_html($r->village_name?:'—'); ?></td><td><?php echo esc_html(ucfirst($r->status)); ?></td><td><?php echo esc_html(($r->last_activity?mysql2date(get_option('date_format'),$r->last_activity):'—')); ?></td></tr><?php endforeach;else: ?><tr><td colspan="7">No volunteer records found.</td></tr><?php endif; ?></tbody></table></div></div>
          <div class="kc-report-tab-panel" data-report-panel="members"><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>#</th><th>Name</th><th>Mobile No.</th><th>Panchayat</th><th>Village</th><th>Voting Members</th><th>Last Activity</th></tr></thead><tbody><?php if($detail_members):$i=0;foreach($detail_members as $r):$i++; $kc_voting_names=is_string($r->family_members)?json_decode($r->family_members,true):[]; if(!is_array($kc_voting_names))$kc_voting_names=[]; $kc_voting_names=array_values(array_filter(array_map('sanitize_text_field',$kc_voting_names))); ?><tr><td><?php echo $i; ?></td><td><?php echo esc_html($r->full_name); ?></td><td><?php echo esc_html($r->phone?:'—'); ?></td><td><?php echo esc_html($r->panchayat_name?:'—'); ?></td><td><?php echo esc_html($r->village_name?:'—'); ?></td><td><?php echo $kc_voting_names?esc_html(implode(', ',$kc_voting_names)):esc_html((int)$r->voting_members ? 'Names not available in saved registration record' : '—'); ?></td><td><?php echo esc_html(($r->last_activity?mysql2date(get_option('date_format'),$r->last_activity):'—')); ?></td></tr><?php endforeach;else: ?><tr><td colspan="7">No team member records found.</td></tr><?php endif; ?></tbody></table></div></div>
          <div class="kc-report-tab-panel" data-report-panel="activities"><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>#</th><th>Activity</th><th>Volunteer</th><th>Date</th><th>Location</th><th>Status</th><th>People Reached</th></tr></thead><tbody><?php if($detail_activities):$i=0;foreach($detail_activities as $r):$i++; ?><tr><td><?php echo $i; ?></td><td><?php echo esc_html($r->title); ?></td><td><?php echo esc_html($r->display_name?:'—'); ?></td><td><?php echo esc_html($r->activity_date); ?></td><td><?php echo esc_html($r->location_name?:'—'); ?></td><td><?php echo esc_html(ucwords(str_replace('_',' ',$r->status))); ?></td><td><?php echo number_format_i18n((int)$r->people_reached); ?></td></tr><?php endforeach;else: ?><tr><td colspan="7">No activities found.</td></tr><?php endif; ?></tbody></table></div></div>
          <div class="kc-report-tab-panel" data-report-panel="panchayat"><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>#</th><th>Panchayat</th><th>Volunteers</th><th>Team Members</th><th>% Rate</th></tr></thead><tbody><?php if($panchayat_rows):$i=0;foreach($panchayat_rows as $r):$i++; ?><tr><td><?php echo $i; ?></td><td><?php echo esc_html($r->name); ?></td><td><?php echo number_format_i18n((int)$r->volunteers); ?></td><td><?php echo number_format_i18n((int)$r->members); ?></td><td><?php echo isset($r->participation_rate)?number_format_i18n((float)$r->participation_rate,1).'%':'0%'; ?></td></tr><?php endforeach;else: ?><tr><td colspan="5">No Panchayat locations found. Check location type values.</td></tr><?php endif; ?></tbody></table></div></div>
          <div class="kc-report-tab-panel" data-report-panel="village"><div class="kc-vd-table-wrap"><table class="kc-vd-table"><thead><tr><th>#</th><th>Village</th><th>Parent Location</th><th>Volunteers</th><th>Team Members</th><th>Voting Members</th><th>Total People</th></tr></thead><tbody><?php if($village_rows):$i=0;foreach($village_rows as $r):$i++; ?><tr><td><?php echo $i; ?></td><td><?php echo esc_html($r->name); ?></td><td><?php echo esc_html($r->parent_name?:'—'); ?></td><td><?php echo number_format_i18n((int)$r->volunteers); ?></td><td><?php echo number_format_i18n((int)$r->members); ?></td><td><?php echo number_format_i18n((int)$r->voting_members); ?></td><td><?php echo number_format_i18n((int)$r->total_people); ?></td></tr><?php endforeach;else: ?><tr><td colspan="7">No Village locations found. Check location type values.</td></tr><?php endif; ?></tbody></table></div></div>
          <div class="kc-report-actions"><button type="button" class="kc-button" onclick="window.print()">Print / Save PDF</button><button type="button" class="kc-button kc-report-excel" data-report-csv>Export Current Table CSV</button></div></section>
          <script>(function(){var root=document.currentScript&&document.currentScript.previousElementSibling;if(!root||!root.classList.contains('kc-report-detailed')){root=document.querySelector('.kc-report-detailed');}if(!root||root.dataset.ready)return;root.dataset.ready='1';var tabs=root.querySelectorAll('[data-report-tab]'),panels=root.querySelectorAll('[data-report-panel]');tabs.forEach(function(b){b.addEventListener('click',function(){tabs.forEach(function(x){var on=x===b;x.classList.toggle('is-active',on);x.setAttribute('aria-selected',on?'true':'false')});panels.forEach(function(p){p.classList.toggle('is-active',p.getAttribute('data-report-panel')===b.getAttribute('data-report-tab'))})})});var search=root.querySelector('.kc-report-search');if(search)search.addEventListener('input',function(){var panel=root.querySelector('.kc-report-tab-panel.is-active');if(!panel)return;panel.querySelectorAll('tbody tr').forEach(function(row){row.hidden=search.value.trim()&&!row.textContent.toLowerCase().includes(search.value.trim().toLowerCase())})});var dashboard=root.closest('.kc-report-dashboard');var filterForm=dashboard.querySelector('.kc-report-filters');if(filterForm){var pSelect=filterForm.querySelector('[name=kc_panchayat_filter]'),vSelect=filterForm.querySelector('[name=kc_village_filter]');if(pSelect&&vSelect){function filterVillages(){Array.from(vSelect.options).forEach(function(option){if(!option.value){option.hidden=false;return;}option.hidden=!!pSelect.value&&option.dataset.parent!==pSelect.value;});if(vSelect.selectedOptions[0]&&vSelect.selectedOptions[0].hidden)vSelect.value='0';}pSelect.addEventListener('change',filterVillages);filterVillages();}filterForm.querySelectorAll('select').forEach(function(select){select.addEventListener('change',function(){filterForm.submit();});});}var download=dashboard.querySelector('[data-download-report]');var csv=root.querySelector('[data-report-csv]');if(download)download.addEventListener('click',function(){if(csv)csv.click();});if(csv)csv.addEventListener('click',function(){var panel=root.querySelector('.kc-report-tab-panel.is-active'),table=panel&&panel.querySelector('table');if(!table)return;var lines=Array.from(table.rows).map(function(row){return Array.from(row.cells).map(function(cell){return '"'+cell.innerText.replace(/"/g,'""').replace(/\s+/g,' ').trim()+'"'}).join(',')});var blob=new Blob(['\ufeff'+lines.join('\r\n')],{type:'text/csv;charset=utf-8;'}),url=URL.createObjectURL(blob),a=document.createElement('a');a.href=url;a.download='kc-report-'+(root.querySelector('[data-report-tab].is-active').dataset.reportTab)+'.csv';a.click();URL.revokeObjectURL(url)})})();</script></section>
        <?php endif; ?></div>
        <?php $html=ob_get_clean(); return $this->wrap_portal_page($html,$section);
    }
}

new KC_Volunteer_Management();
