<?php
if (!defined('ABSPATH')) exit;

/**
 * Public profile page (presentation only) and the current user edit form:
 * [bh_profile] (with ?bh_user= shows that person) and [bh_profile_link user_id="123"].
 */
class BHI_PublicProfile {
    public static function init(): void {
        add_shortcode('bh_profile', [__CLASS__, 'render_shortcode']);
        add_shortcode('bh_profile_link', [__CLASS__, 'render_link_shortcode']);
        add_action('wp_enqueue_scripts', [__CLASS__, 'maybe_enqueue']);
        add_action('admin_post_bhi_save_profile', [__CLASS__, 'handle_save']);
        add_action('admin_post_bhi_delete_profile_data', [__CLASS__, 'handle_delete']);
        add_filter('bhi_report_target_label', [__CLASS__, 'report_target_label'], 10, 3);

        // The edit form is also a portal panel; the public page stays separate.
        add_filter('bhi_portal_panels', [__CLASS__, 'register_portal_panel']);
    }

    /**
     * Whether the shareable public profile page is live (off for now). Gates
     * only the public page, slug, links and [bh_profile_link]; the editor stays.
     * Stored data is untouched; set `bhi_public_profiles` true to restore.
     */
    public static function public_enabled(): bool {
        return (bool) apply_filters('bhi_public_profiles', false);
    }

    /**
     * @param array<int, array<string, mixed>> $panels
     * @return array<int, array<string, mixed>>
     */
    public static function register_portal_panel($panels): array {
        $panels[] = [
            'id' => 'profile',
            'label' => OUS_Words::get('admin.public_profile.profile'),
            'icon' => 'dashicons-admin-users',
            'render' => [__CLASS__, 'render_portal_panel'],
            'priority' => 10,
        ];
        return $panels;
    }

    // The same edit form and handlers, echoed into the portal shell.
    public static function render_portal_panel(): void {
        echo self::render_edit_form(get_current_user_id());
    }

    /** @param mixed $label */
    public static function report_target_label($label, string $type, int $id): string {
        if ($type !== 'profile') return $label;
        $user = get_userdata($id);
        return 'Profile: ' . ($user ? $user->display_name . ' (' . $user->user_email . ')' : OUS_Words::get('admin.public_profile.user') . $id);
    }

    public static function maybe_enqueue(): void {
        global $post;
        // has_shortcode() is false inside the portal, so detect it directly.
        $on_portal = class_exists('BHI_Portal') && BHI_Portal::is_portal_context();
        if (!$on_portal && (!$post || !has_shortcode($post->post_content, 'bh_profile'))) return;
        wp_enqueue_style('bhi-public-profile', OUS_URL . 'assets/css/public-profile.css', [], OUS_VER);
        $fonts = BHY_Style::google_fonts_url();
        if ($fonts) wp_enqueue_style('bhi-fonts', $fonts, [], null);
        echo '<style id="bhi-style-tokens">' . BHY_Style::inline_css() . '</style>';

        // Small inline script for link-in-bio row add/remove.
        wp_register_script('bhi-public-profile', false, [], OUS_VER, true);
        wp_enqueue_script('bhi-public-profile');
        wp_add_inline_script('bhi-public-profile', '
            document.addEventListener("click", function (e) {
                if (e.target.matches("[data-bhi-bio-link-add]")) {
                    var wrap = document.querySelector("[data-bhi-bio-links]");
                    if (!wrap || wrap.children.length >= ' . (int) BHI_Profiles::MAX_LINKS . ') return;
                    var row = document.createElement("div");
                    row.className = "bhi-bio-link-row";
                    row.innerHTML = \'<input type="text" name="link_label[]" placeholder="Label (e.g. New single)" />\'
                        + \'<input type="url" name="link_url[]" placeholder="https://..." />\'
                        + \'<button type="button" class="bhi-bio-link-remove" aria-label="Remove link">&times;</button>\';
                    wrap.appendChild(row);
                } else if (e.target.matches(".bhi-bio-link-remove")) {
                    e.target.closest(".bhi-bio-link-row").remove();
                }
            });
        ');
    }

    // Uses OUS_Pages::ensure() to find or create the page hosting [bh_profile],
    // rather than assuming the home page hosts it.
    public static function profile_url(int $user_id): string {
        $data = BHI_Profiles::get($user_id);
        $key = $data['profile_slug'] ?: $user_id;

        $page_id = class_exists('OUS_Pages') ? OUS_Pages::ensure('bh_profile', 'bhi_profile_page_id', 'Profile') : 0;
        $base_url = $page_id ? get_permalink($page_id) : false;

        return add_query_arg('bh_user', $key, $base_url ?: home_url('/'));
    }

    /** @param array<string, mixed>|string $atts */
    public static function render_link_shortcode($atts): string {
        if (!self::public_enabled()) return '';
        $atts = shortcode_atts(['user_id' => 0, 'label' => ''], $atts);
        $user_id = (int) $atts['user_id'];
        if (!$user_id) return '';
        $label = $atts['label'] ?: get_the_author_meta('display_name', $user_id);
        return '<a class="bhi-profile-link" href="' . esc_url(self::profile_url($user_id)) . '">' . esc_html($label) . '</a>';
    }

    public static function render_shortcode(): string {
        $key = isset($_GET['bh_user']) ? sanitize_text_field(wp_unslash($_GET['bh_user'])) : '';

        if ($key === '') {
            if (!is_user_logged_in()) {
                return '<p class="bhi-profile-notice">' . esc_html(OUS_Words::get('admin.public_profile.log_view_edit_profile')) . '</p>';
            }
            return self::render_edit_form(get_current_user_id());
        }

        // Public page disabled: every ?bh_user= lookup gets the same notice.
        if (!self::public_enabled()) {
            return '<p class="bhi-profile-notice">' . esc_html(OUS_Words::get('admin.public_profile.public_profiles_aren_t_available')) . '</p>';
        }

        $user_id = ctype_digit($key) ? (int) $key : 0;
        if ($user_id) {
            // A numeric id resolves only if the profile is public; no back door.
            $data = BHI_Profiles::get($user_id);
            if (!$data['profile_public']) $user_id = 0;
        } else {
            $user_id = BHI_Profiles::get_by_slug($key);
        }

        if (!$user_id || !get_userdata($user_id)) {
            return '<p class="bhi-profile-notice">' . esc_html(OUS_Words::get('admin.public_profile.profile_does_not_exist_not')) . '</p>';
        }

        return self::render_public_view($user_id);
    }

    private static function render_public_view(int $user_id): string {
        if (!self::public_enabled()) {
            return '<p class="bhi-profile-notice">' . esc_html(OUS_Words::get('admin.public_profile.public_profiles_aren_t_available')) . '</p>';
        }
        $data = BHI_Profiles::get($user_id);
        $user = get_userdata($user_id);
        $badges = BHI_Profiles::badges_for($user_id);

        if (BHI_Profiles::is_hidden($user_id, 'banner')) $data['banner_id'] = 0;
        if (BHI_Profiles::is_hidden($user_id, 'bio')) $data['bio'] = '';
        $avatar = $data['avatar_id'] ? wp_get_attachment_image_url((int) $data['avatar_id'], 'medium') : '';
        $banner = $data['banner_id'] ? wp_get_attachment_image_url((int) $data['banner_id'], 'large') : '';
        if (!$avatar) $avatar = get_avatar_url($user_id, ['size' => 200]);

        // Person, not MusicGroup: an individual account, not necessarily a band.
        if (class_exists('BH_SEO')) {
            BH_SEO::set_page_data([
                'title' => $user->display_name . ' — ' . get_bloginfo('name'),
                'description' => $data['bio'] ?: ($user->display_name . '\'s profile on ' . get_bloginfo('name')),
                'url' => self::profile_url($user_id),
                'image' => $avatar,
                'type' => 'profile',
                'schema' => [
                    '@context' => 'https://schema.org',
                    '@type' => 'Person',
                    'name' => $user->display_name,
                    'url' => self::profile_url($user_id),
                    'image' => $avatar ?: null,
                    'description' => $data['bio'] ?: null,
                ],
            ]);
        }

        ob_start(); ?>
        <div class="bhi-profile bhi-profile--public">
            <?php if ($banner): ?>
                <div class="bhi-profile__banner" style="background-image:url('<?php echo esc_url($banner); ?>')"></div>
            <?php endif; ?>
            <div class="bhi-profile__header">
                <img class="bhi-profile__avatar" src="<?php echo esc_url($avatar); ?>" alt="<?php echo esc_attr($user->display_name); ?>" />
                <h2 class="bhi-profile__name"><?php echo esc_html($user->display_name); ?></h2>
                <?php if ($badges): ?>
                    <div class="bhi-profile__badges">
                        <?php foreach ($badges as $badge):
                            $label = esc_html($badge['label'] ?? '');
                            if ($label === '') continue;
                            $url = !empty($badge['url']) ? esc_url($badge['url']) : '';
                        ?>
                            <?php if ($url): ?>
                                <a class="bhi-badge" href="<?php echo $url; ?>"><?php echo $label; ?></a>
                            <?php else: ?>
                                <span class="bhi-badge"><?php echo $label; ?></span>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($data['bio']): ?>
                <div class="bhi-profile__bio"><?php echo wp_kses_post(wpautop(esc_html($data['bio']))); ?></div>
            <?php endif; ?>
            <?php if (!empty($data['links'])): ?>
                <div class="bhi-profile__bio-links">
                    <?php foreach ($data['links'] as $link):
                        if (empty($link['label']) || empty($link['url'])) continue;
                    ?>
                        <a class="bhi-bio-link" href="<?php echo esc_url($link['url']); ?>" target="_blank" rel="noopener noreferrer">
                            <?php echo esc_html($link['label']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <ul class="bhi-profile__links">
                <?php if ($data['real_name_public'] && $data['real_name']): ?>
                    <li><?php echo esc_html($data['real_name']); ?></li>
                <?php endif; ?>
                <?php if ($data['discord_public'] && $data['discord_name']): ?>
                    <li><?php echo OUS_Words::get('admin.public_profile.discord'); ?> <?php echo esc_html($data['discord_name']); ?></li>
                <?php endif; ?>
                <?php if ($data['twitch_public'] && $data['twitch_name']): ?>
                    <li><a href="https://twitch.tv/<?php echo esc_attr($data['twitch_name']); ?>"><?php echo OUS_Words::get('admin.public_profile.twitch'); ?></a></li>
                <?php endif; ?>
                <?php if ($data['youtube_public'] && $data['youtube_name']): ?>
                    <li><a href="https://youtube.com/<?php echo esc_attr($data['youtube_name']); ?>"><?php echo OUS_Words::get('admin.public_profile.youtube'); ?></a></li>
                <?php endif; ?>
                <?php if ($data['instagram_public'] && $data['instagram_name']): ?>
                    <li><a href="https://instagram.com/<?php echo esc_attr(ltrim($data['instagram_name'], '@')); ?>"><?php echo OUS_Words::e('admin.public_profile.instagram'); ?></a></li>
                <?php endif; ?>
            </ul>
            <?php if (get_current_user_id() !== $user_id && class_exists('BHI_Reports')): ?>
                <?php echo BHI_Reports::report_button_html('profile', $user_id); ?>
            <?php endif; ?>
        </div>
        <?php
        return ob_get_clean();
    }

    private static function render_edit_form(int $user_id): string {
        $data = BHI_Profiles::get($user_id);
        $notice = isset($_GET['bhi_saved']) ? '<p class="bhi-profile-notice bhi-profile-notice--ok">' . esc_html(OUS_Words::get('admin.public_profile.profile_saved')) . '</p>' : '';
        if (isset($_GET['bhi_deleted'])) {
            $notice = '<p class="bhi-profile-notice bhi-profile-notice--ok">' . esc_html(OUS_Words::get('admin.public_profile.profile_data_has_been_cleared')) . '</p>';
        }
        if (isset($_GET['bhi_error'])) {
            $notice = '<p class="bhi-profile-notice bhi-profile-notice--error">' . esc_html(sanitize_text_field(wp_unslash($_GET['bhi_error']))) . '</p>';
        }

        ob_start(); ?>
        <div class="bhi-profile bhi-profile--edit">
            <?php BHI_AccountDetails::render($user_id); ?>

            <div class="bhi-sign-in-details" id="bhi-profile"><h2><?php echo OUS_Words::e('account.profile_heading'); ?></h2>
            <?php echo $notice; ?>
            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="bhi_save_profile" />
                <?php wp_nonce_field('bhi_save_profile', 'bhi_profile_nonce'); ?>
                <input type="hidden" name="_wp_http_referer" value="<?php echo esc_url(remove_query_arg(['bhi_saved', 'bhi_error', 'bhi_deleted', 'bhi_details', 'bhi_details_error', 'bhi_box'])); ?>" />

                <label><?php echo OUS_Words::e('account.screen_name'); ?>

                    <input type="text" name="screen_name" value="<?php echo esc_attr((string) get_the_author_meta('display_name', $user_id)); ?>" maxlength="<?php echo (int) BHI_AccountDetails::NAME_MAX; ?>" autocomplete="nickname" required />
                    <span class="bhi-current"><?php echo OUS_Words::e('account.screen_name_hint'); ?></span>
                </label>
                <?php if (!self::public_enabled()): ?><p class="bhi-profile-later"><?php echo OUS_Words::e('account.profile_later'); ?></p><?php endif; ?>
                <label><?php echo OUS_Words::get('admin.public_profile.avatar'); ?>

                    <input type="file" name="avatar_file" accept="image/*" />
                    <?php if ($data['avatar_id']): ?><span class="bhi-current"><?php echo OUS_Words::get('admin.public_profile.current_image_set'); ?></span><?php endif; ?>
                </label>
                <label><?php echo OUS_Words::get('admin.public_profile.banner'); ?>

                    <input type="file" name="banner_file" accept="image/*" />
                    <?php if ($data['banner_id']): ?><span class="bhi-current"><?php echo OUS_Words::get('admin.public_profile.current_image_set'); ?></span><?php endif; ?>
                </label>
                <label class="bhi-checkbox"><input type="checkbox" name="hide_banner" value="1" <?php checked(BHI_Profiles::is_hidden($user_id, 'banner')); ?> /> <?php echo OUS_Words::e('account.hide_banner'); ?></label>
                <label><?php echo OUS_Words::get('admin.public_profile.bio'); ?>

                    <textarea name="bio" rows="4" maxlength="2000"><?php echo esc_textarea($data['bio']); ?></textarea>
                </label>
                <label class="bhi-checkbox"><input type="checkbox" name="hide_bio" value="1" <?php checked(BHI_Profiles::is_hidden($user_id, 'bio')); ?> /> <?php echo OUS_Words::e('account.hide_bio'); ?></label>
                <?php if (self::public_enabled()): ?>
                <label><?php echo OUS_Words::get('admin.public_profile.profile_url_slug'); ?>

                    <input type="text" name="profile_slug" value="<?php echo esc_attr($data['profile_slug']); ?>" placeholder="your-name" />
                </label>
                <label class="bhi-checkbox">
                    <input type="checkbox" name="profile_public" value="1" <?php checked($data['profile_public'], 1); ?> />
                    <?php echo OUS_Words::get('admin.public_profile.make_my_profile_page_public'); ?>

                </label>

                <fieldset class="bhi-bio-links-field">
                    <legend><?php echo OUS_Words::get('admin.public_profile.links'); ?></legend>
                    <div class="bhi-bio-links-rows" data-bhi-bio-links>
                        <?php
                        $links = $data['links'] ?: [];
                        if (!$links) $links = [['label' => '', 'url' => '']];
                        foreach ($links as $link): ?>
                            <div class="bhi-bio-link-row">
                                <input type="text" name="link_label[]" value="<?php echo esc_attr($link['label'] ?? ''); ?>" placeholder="Label (e.g. New single)" />
                                <input type="url" name="link_url[]" value="<?php echo esc_attr($link['url'] ?? ''); ?>" placeholder="https://..." />
                                <button type="button" class="bhi-bio-link-remove" aria-label="Remove link">&times;</button>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <button type="button" class="bhi-btn bhi-btn--secondary" data-bhi-bio-link-add><?php echo OUS_Words::get('admin.public_profile.add_link'); ?></button>
                    <p class="bhi-current"><?php echo OUS_Words::get('admin.public_profile.up'); ?> <?php echo (int) BHI_Profiles::MAX_LINKS; ?> <?php echo OUS_Words::get('admin.public_profile.buttons_shown_public_profile_page'); ?></p>
                </fieldset>
                <?php endif; ?>

                <?php // The contest entry form asks for a real name itself.
                if (self::public_enabled()): ?>
                <fieldset>
                    <legend><?php echo OUS_Words::get('admin.public_profile.real_name'); ?></legend>
                    <input type="text" name="real_name" value="<?php echo esc_attr($data['real_name']); ?>" />
                    <label class="bhi-checkbox"><input type="checkbox" name="real_name_public" value="1" <?php checked($data['real_name_public'], 1); ?> /> <?php echo OUS_Words::get('admin.public_profile.show_publicly'); ?></label>
                </fieldset>
                <?php endif; ?>
                <p class="bhi-current bhi-social-hint"><?php echo OUS_Words::e('account.social_hint'); ?></p>
                <fieldset>
                    <legend><?php echo OUS_Words::get('admin.public_profile.discord_2'); ?></legend>
                    <input type="text" name="discord_name" value="<?php echo esc_attr($data['discord_name']); ?>" />
                    <label class="bhi-checkbox"><input type="checkbox" name="discord_public" value="1" <?php checked($data['discord_public'], 1); ?> /> <?php echo OUS_Words::get('admin.public_profile.show_publicly'); ?></label>
                </fieldset>
                <fieldset>
                    <legend><?php echo OUS_Words::get('admin.public_profile.twitch'); ?></legend>
                    <input type="text" name="twitch_name" value="<?php echo esc_attr($data['twitch_name']); ?>" />
                    <label class="bhi-checkbox"><input type="checkbox" name="twitch_public" value="1" <?php checked($data['twitch_public'], 1); ?> /> <?php echo OUS_Words::get('admin.public_profile.show_publicly'); ?></label>
                </fieldset>
                <fieldset>
                    <legend><?php echo OUS_Words::get('admin.public_profile.youtube'); ?></legend>
                    <input type="text" name="youtube_name" value="<?php echo esc_attr($data['youtube_name']); ?>" />
                    <label class="bhi-checkbox"><input type="checkbox" name="youtube_public" value="1" <?php checked($data['youtube_public'], 1); ?> /> <?php echo OUS_Words::get('admin.public_profile.show_publicly'); ?></label>
                </fieldset>
                <fieldset>
                    <legend><?php echo OUS_Words::get('admin.public_profile.instagram'); ?></legend>
                    <input type="text" name="instagram_name" value="<?php echo esc_attr($data['instagram_name']); ?>" />
                    <label class="bhi-checkbox"><input type="checkbox" name="instagram_public" value="1" <?php checked($data['instagram_public'], 1); ?> /> <?php echo OUS_Words::get('admin.public_profile.show_publicly'); ?></label>
                </fieldset>

                <button type="submit" class="bhi-btn bhi-btn--primary"><?php echo OUS_Words::get('admin.public_profile.save_profile'); ?></button>
                <?php if (self::public_enabled() && $data['profile_public']): ?>
                    <a class="bhi-view-link" href="<?php echo esc_url(self::profile_url($user_id)); ?>"><?php echo OUS_Words::get('admin.public_profile.view_public_page'); ?></a>
                <?php endif; ?>
            </form>
            </div>

            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="bhi-delete-form"
                  onsubmit="return confirm('Clear your bio, pictures and contest contact details? This can\'t be undone. Your account, courses, notes and orders are not affected.');">
                <input type="hidden" name="action" value="bhi_delete_profile_data" />
                <?php wp_nonce_field('bhi_delete_profile_data', 'bhi_delete_nonce'); ?>
                <input type="hidden" name="_wp_http_referer" value="<?php echo esc_url(remove_query_arg(['bhi_saved', 'bhi_error', 'bhi_deleted', 'bhi_details', 'bhi_details_error', 'bhi_box'])); ?>" />
                <button type="submit" class="bhi-btn bhi-btn--danger"><?php echo OUS_Words::get('admin.public_profile.delete_my_profile_data'); ?></button>
                <span class="bhi-current"><?php echo OUS_Words::get('admin.public_profile.removes_bio_images_slug_handles'); ?></span>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    public static function handle_delete(): void {
        if (!is_user_logged_in()) wp_die(OUS_Words::get('admin.public_profile.not_logged'));
        if (!isset($_POST['bhi_delete_nonce']) || !wp_verify_nonce($_POST['bhi_delete_nonce'], 'bhi_delete_profile_data')) {
            wp_die(OUS_Words::get('admin.media_wizard.security_check_failed'));
        }
        $referer = !empty($_POST['_wp_http_referer']) ? esc_url_raw($_POST['_wp_http_referer']) : home_url('/');
        BHI_Profiles::delete_personal_data(get_current_user_id());
        wp_safe_redirect(add_query_arg('bhi_deleted', '1', $referer) . '#bhi-profile');
        exit;
    }

    public static function handle_save(): void {
        if (!is_user_logged_in()) wp_die(OUS_Words::get('admin.public_profile.not_logged'));
        if (!isset($_POST['bhi_profile_nonce']) || !wp_verify_nonce($_POST['bhi_profile_nonce'], 'bhi_save_profile')) {
            wp_die(OUS_Words::get('admin.media_wizard.security_check_failed'));
        }

        $user_id = get_current_user_id();
        $referer = !empty($_POST['_wp_http_referer']) ? esc_url_raw($_POST['_wp_http_referer']) : home_url('/');

        $link_labels = isset($_POST['link_label']) ? (array) wp_unslash($_POST['link_label']) : [];
        $link_urls = isset($_POST['link_url']) ? (array) wp_unslash($_POST['link_url']) : [];
        $links = [];
        foreach ($link_labels as $i => $label) {
            $links[] = ['label' => $label, 'url' => $link_urls[$i] ?? ''];
        }

        // Public page disabled: never accept its fields from a POST and leave
        // previously saved slug/links untouched.
        $public_on = self::public_enabled();

        $data = [
            'bio' => isset($_POST['bio']) ? wp_unslash($_POST['bio']) : '',
            'discord_name' => isset($_POST['discord_name']) ? wp_unslash($_POST['discord_name']) : '',
            'twitch_name' => isset($_POST['twitch_name']) ? wp_unslash($_POST['twitch_name']) : '',
            'youtube_name' => isset($_POST['youtube_name']) ? wp_unslash($_POST['youtube_name']) : '',
            'instagram_name' => isset($_POST['instagram_name']) ? wp_unslash($_POST['instagram_name']) : '',
            'discord_public' => !empty($_POST['discord_public']),
            'twitch_public' => !empty($_POST['twitch_public']),
            'youtube_public' => !empty($_POST['youtube_public']),
            'instagram_public' => !empty($_POST['instagram_public']),
            'profile_slug' => ($public_on && isset($_POST['profile_slug'])) ? wp_unslash($_POST['profile_slug']) : BHI_Profiles::get($user_id)['profile_slug'],
            'links' => $public_on ? $links : BHI_Profiles::get($user_id)['links'],
            'profile_public' => $public_on && !empty($_POST['profile_public']),
        ];
        // WHY only then: the boxes aren't shown otherwise, and saving blanks would wipe what a contest entry stored.
        if ($public_on) $data += [
            'real_name' => isset($_POST['real_name']) ? wp_unslash($_POST['real_name']) : '',
            'real_name_public' => !empty($_POST['real_name_public']),
        ];

        if (!empty($_FILES['avatar_file']['name'])) {
            $id = self::handle_image_upload('avatar_file', $user_id);
            if (is_wp_error($id)) {
                wp_safe_redirect(add_query_arg('bhi_error', rawurlencode($id->get_error_message()), $referer) . '#bhi-profile');
                exit;
            }
            if ($id) $data['avatar_id'] = $id;
        }
        if (!empty($_FILES['banner_file']['name'])) {
            $id = self::handle_image_upload('banner_file', $user_id);
            if (is_wp_error($id)) {
                wp_safe_redirect(add_query_arg('bhi_error', rawurlencode($id->get_error_message()), $referer) . '#bhi-profile');
                exit;
            }
            if ($id) $data['banner_id'] = $id;
        }

        if (isset($_POST['screen_name']) && is_string($_POST['screen_name'])) {
            $name = trim(sanitize_text_field(wp_unslash($_POST['screen_name'])));
            $problem = BHI_AccountDetails::screen_name_problem($name);
            if ($problem !== '') {
                wp_safe_redirect(add_query_arg('bhi_error', rawurlencode($problem), $referer) . '#bhi-profile');
                exit;
            }
            wp_update_user(['ID' => $user_id, 'display_name' => wp_slash($name), 'nickname' => wp_slash($name)]);
        }

        foreach (BHI_Profiles::HIDEABLE as $what) BHI_Profiles::set_hidden($user_id, $what, !empty($_POST['hide_' . $what]));
        $result = BHI_Profiles::save($user_id, $data);
        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg('bhi_error', rawurlencode($result->get_error_message()), $referer) . '#bhi-profile');
            exit;
        }

        wp_safe_redirect(add_query_arg('bhi_saved', '1', $referer) . '#bhi-profile');
        exit;
    }

    // Images only, via core's media_handle_upload(), attributed to the user.
    // WHY: bh_member accounts lack upload_files, so it is granted for this one
    // call only (never persisted), on top of the mimetype/size checks.
    /** @return int|\WP_Error */
    private static function handle_image_upload(string $field, int $user_id) {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';

        $file = $_FILES[$field];
        $type = wp_check_filetype($file['name']);
        if (!$type['type'] || strpos($type['type'], 'image/') !== 0) {
            return new WP_Error('bad_type', OUS_Words::get('admin.public_profile.please_upload_image_file'));
        }
        if ($file['size'] > 8 * 1024 * 1024) {
            return new WP_Error('too_big', OUS_Words::get('admin.public_profile.image_must_smaller_than_8mb'));
        }

        $grant_upload_cap = function ($allcaps) {
            $allcaps['upload_files'] = true;
            return $allcaps;
        };
        add_filter('user_has_cap', $grant_upload_cap);
        $attachment_id = media_handle_upload($field, 0, ['post_author' => $user_id]);
        remove_filter('user_has_cap', $grant_upload_cap);

        if (is_wp_error($attachment_id)) return $attachment_id;
        return $attachment_id;
    }
}
