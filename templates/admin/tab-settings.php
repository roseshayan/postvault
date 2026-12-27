<?php
/**
 * Settings, modular Marketplace License layer, and Maintenance Tools tab view.
 *
 * @package PostVault
 */

defined('ABSPATH') || exit;
?>
<div class="pv-grid-2">
    <div class="pv-card">
        <div class="pv-card-head">
            <div>
                <h2><i class="ri-settings-4-line"></i> <?php esc_html_e('General Settings', 'postvault'); ?></h2>
                <p><?php esc_html_e('Control language, Jalali dates, batch defaults, white-label title, and uninstall behavior.', 'postvault'); ?></p>
            </div>
        </div>
        <form id="pv-settings-form">
            <div class="pv-grid-2">
                <div class="pv-field">
                    <label for="pv-set-locale"><?php esc_html_e('Interface Language', 'postvault'); ?></label>
                    <select id="pv-set-locale" name="ui_locale" class="pv-select">
                        <option value="auto" <?php selected($settings['ui_locale'], 'auto'); ?>><?php esc_html_e('Auto (Match WordPress)', 'postvault'); ?></option>
                        <option value="fa_IR" <?php selected($settings['ui_locale'], 'fa_IR'); ?>><?php esc_html_e('Persian (RTL)', 'postvault'); ?></option>
                        <option value="en_US" <?php selected($settings['ui_locale'], 'en_US'); ?>><?php esc_html_e('English (LTR)', 'postvault'); ?></option>
                    </select>
                </div>
                <div class="pv-field">
                    <label for="pv-set-brand"><?php esc_html_e('White-Label Title (optional)', 'postvault'); ?></label>
                    <input type="text" id="pv-set-brand" name="white_label_name" class="pv-input" value="<?php echo esc_attr((string) $settings['white_label_name']); ?>" placeholder="PostVault">
                </div>
            </div>

            <div class="pv-grid-3">
                <div class="pv-field">
                    <label for="pv-set-batch"><?php esc_html_e('Default Post Batch', 'postvault'); ?></label>
                    <input type="number" id="pv-set-batch" name="default_batch_size" class="pv-input pv-ltr-input" value="<?php echo esc_attr((string) $settings['default_batch_size']); ?>" min="5" max="200">
                </div>
                <div class="pv-field">
                    <label for="pv-set-mbatch"><?php esc_html_e('Default Media Batch', 'postvault'); ?></label>
                    <input type="number" id="pv-set-mbatch" name="default_media_batch_size" class="pv-input pv-ltr-input" value="<?php echo esc_attr((string) $settings['default_media_batch_size']); ?>" min="5" max="100">
                </div>
                <div class="pv-field">
                    <label for="pv-set-tmp"><?php esc_html_e('Temp Cleanup (hours)', 'postvault'); ?></label>
                    <input type="number" id="pv-set-tmp" name="auto_cleanup_tmp_hours" class="pv-input pv-ltr-input" value="<?php echo esc_attr((string) $settings['auto_cleanup_tmp_hours']); ?>" min="1" max="720">
                </div>
            </div>

            <div class="pv-field">
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Jalali (Solar Hijri) Dates', 'postvault'); ?></strong><small><?php esc_html_e('Show Persian Jalali dates inside tables and reports', 'postvault'); ?></small></span>
                    <input type="checkbox" name="use_jalali_dates" value="1" <?php checked(!empty($settings['use_jalali_dates'])); ?>><span class="pv-switch"></span>
                </label>
            </div>
            <div class="pv-field">
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Delete Data on Uninstall', 'postvault'); ?></strong><small><?php esc_html_e('Remove database tables, options & backup archives if plugin is deleted', 'postvault'); ?></small></span>
                    <input type="checkbox" name="delete_data_on_uninstall" value="1" <?php checked(!empty($settings['delete_data_on_uninstall'])); ?>><span class="pv-switch"></span>
                </label>
            </div>

            <button type="submit" class="pv-btn pv-btn-primary">
                <i class="ri-save-3-line"></i><span><?php esc_html_e('Save Settings', 'postvault'); ?></span>
            </button>
        </form>
    </div>

    <div class="pv-stack-col">
        <?php
        $license_providers = $plugin->license()->providers();
        $single_provider = count($license_providers) === 1 ? reset($license_providers) : null;
        ?>
        <div class="pv-card">
            <div class="pv-card-head">
                <div>
                    <h2><i class="ri-key-2-line"></i> <?php esc_html_e('License Activation', 'postvault'); ?></h2>
                    <p>
                        <?php
                        if ($single_provider) {
                            echo esc_html($single_provider->label());
                        } else {
                            esc_html_e('Activate and verify your plugin license key for updates and support.', 'postvault');
                        }
                        ?>
                    </p>
                </div>
                <span id="pv-license-badge" class="pv-badge pv-badge-<?php echo !empty($license['valid']) ? 'success' : 'warning'; ?>">
                    <?php echo esc_html((string) $license['status']); ?>
                </span>
            </div>
            <p id="pv-license-msg" class="pv-muted pv-small"><?php echo esc_html((string) $license['message']); ?></p>
            <form id="pv-license-form">
                <?php if ($single_provider) : ?>
                    <input type="hidden" id="pv-lic-provider" name="license_provider" value="<?php echo esc_attr($single_provider->id()); ?>">
                <?php else : ?>
                    <div class="pv-field">
                        <label for="pv-lic-provider"><?php esc_html_e('License Provider', 'postvault'); ?></label>
                        <select id="pv-lic-provider" name="license_provider" class="pv-select">
                            <?php foreach ($license_providers as $pid => $pobj) : ?>
                                <option value="<?php echo esc_attr((string) $pid); ?>" <?php selected($settings['license_provider'], $pid); ?>>
                                    <?php echo esc_html($pobj->label()); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="pv-field">
                    <label for="pv-lic-key"><?php esc_html_e('License Key / Token', 'postvault'); ?></label>
                    <input type="text" id="pv-lic-key" name="license_key" class="pv-input pv-ltr-input" value="<?php echo esc_attr((string) $settings['license_key']); ?>" placeholder="XXXX-XXXX-XXXX-XXXX">
                </div>
                <div class="pv-field">
                    <label for="pv-lic-url"><?php esc_html_e('Verification API Endpoint (optional)', 'postvault'); ?></label>
                    <input type="url" id="pv-lic-url" name="license_api_url" class="pv-input pv-ltr-input" value="<?php echo esc_attr((string) $settings['license_api_url']); ?>" placeholder="https://api.example.com/license/verify">
                </div>
                <div class="pv-inline-actions">
                    <button type="submit" class="pv-btn pv-btn-primary">
                        <i class="ri-shield-keyhole-line"></i><span><?php esc_html_e('Activate / Save', 'postvault'); ?></span>
                    </button>
                    <button type="button" id="pv-btn-deactivate-license" class="pv-btn pv-btn-outline">
                        <i class="ri-close-circle-line"></i><span><?php esc_html_e('Clear License', 'postvault'); ?></span>
                    </button>
                </div>
            </form>
        </div>

        <div class="pv-card">
            <div class="pv-card-head">
                <div>
                    <h2><i class="ri-tools-line"></i> <?php esc_html_e('Maintenance Tools', 'postvault'); ?></h2>
                    <p><?php esc_html_e('Free disk space by cleaning orphaned staging workspaces.', 'postvault'); ?></p>
                </div>
            </div>
            <button type="button" id="pv-btn-cleanup-tmp" class="pv-btn pv-btn-outline">
                <i class="ri-brush-line"></i><span><?php esc_html_e('Clean Temporary Workspaces', 'postvault'); ?></span>
            </button>
        </div>
    </div>
</div>
