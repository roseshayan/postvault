<?php
/**
 * Automated WP-Cron schedules tab view.
 *
 * @package PostVault
 */

use PostVault\I18n;

defined('ABSPATH') || exit;
?>
<div class="pv-grid-2">
    <div class="pv-card">
        <div class="pv-card-head">
            <div>
                <h2><i class="ri-add-circle-line"></i> <?php esc_html_e('Create Scheduled Backup', 'postvault'); ?></h2>
                <p><?php esc_html_e('Automate recurring exports with retention pruning and optional email notifications.', 'postvault'); ?></p>
            </div>
        </div>
        <form id="pv-schedule-form">
            <div class="pv-field">
                <label for="pv-sch-name"><?php esc_html_e('Schedule Name', 'postvault'); ?></label>
                <input type="text" id="pv-sch-name" name="name" class="pv-input" required placeholder="<?php esc_attr_e('Daily Full Article Backup', 'postvault'); ?>">
            </div>
            <div class="pv-grid-2">
                <div class="pv-field">
                    <label for="pv-sch-recurrence"><?php esc_html_e('Frequency', 'postvault'); ?></label>
                    <select id="pv-sch-recurrence" name="recurrence" class="pv-select">
                        <option value="daily"><?php esc_html_e('Daily', 'postvault'); ?></option>
                        <option value="twicedaily"><?php esc_html_e('Twice Daily', 'postvault'); ?></option>
                        <option value="hourly"><?php esc_html_e('Hourly', 'postvault'); ?></option>
                        <option value="postvault_weekly"><?php esc_html_e('Weekly', 'postvault'); ?></option>
                        <option value="postvault_monthly"><?php esc_html_e('Monthly', 'postvault'); ?></option>
                    </select>
                </div>
                <div class="pv-field">
                    <label for="pv-sch-email"><?php esc_html_e('Notification Email', 'postvault'); ?></label>
                    <input type="email" id="pv-sch-email" name="notify_email" class="pv-input pv-ltr-input" placeholder="admin@example.com">
                </div>
            </div>
            <div class="pv-grid-2">
                <div class="pv-field">
                    <label for="pv-sch-keep"><?php esc_html_e('Keep Last N Archives', 'postvault'); ?></label>
                    <input type="number" id="pv-sch-keep" name="retention_keep" class="pv-input pv-ltr-input" value="7" min="1" max="100">
                </div>
                <div class="pv-field">
                    <label for="pv-sch-days"><?php esc_html_e('Max Age (days, 0 = off)', 'postvault'); ?></label>
                    <input type="number" id="pv-sch-days" name="retention_days" class="pv-input pv-ltr-input" value="30" min="0" max="365">
                </div>
            </div>
            <div class="pv-field">
                <label class="pv-check">
                    <input type="checkbox" name="is_active" value="1" checked>
                    <span><?php esc_html_e('Enable this schedule immediately', 'postvault'); ?></span>
                </label>
            </div>
            <p class="pv-muted pv-small">
                <i class="ri-information-line"></i>
                <?php esc_html_e('Scheduled backups reuse the export configuration selected in the New Export tab.', 'postvault'); ?>
            </p>
            <button type="submit" class="pv-btn pv-btn-primary">
                <i class="ri-save-3-line"></i>
                <span><?php esc_html_e('Save Schedule', 'postvault'); ?></span>
            </button>
        </form>
    </div>

    <div class="pv-card">
        <div class="pv-card-head">
            <div>
                <h2><i class="ri-calendar-check-line"></i> <?php esc_html_e('Active Schedules', 'postvault'); ?></h2>
                <p><?php esc_html_e('Trigger a manual run or remove existing schedules.', 'postvault'); ?></p>
            </div>
        </div>
        <?php if (empty($schedules)) : ?>
            <div class="pv-empty">
                <i class="ri-calendar-schedule-line"></i>
                <p><?php esc_html_e('No automated backup schedules configured yet.', 'postvault'); ?></p>
            </div>
        <?php else : ?>
            <div class="pv-table-wrap">
                <table class="pv-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('Name', 'postvault'); ?></th>
                            <th><?php esc_html_e('Frequency', 'postvault'); ?></th>
                            <th><?php esc_html_e('Retention', 'postvault'); ?></th>
                            <th><?php esc_html_e('Next Run', 'postvault'); ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($schedules as $sch) : ?>
                            <tr data-schedule-row="<?php echo esc_attr((string) $sch['id']); ?>">
                                <td>
                                    <strong><?php echo esc_html((string) $sch['name']); ?></strong>
                                    <div class="pv-sub-meta">
                                        <span class="pv-badge pv-badge-<?php echo !empty($sch['is_active']) ? 'success' : 'neutral'; ?>">
                                            <?php echo !empty($sch['is_active']) ? esc_html__('Active', 'postvault') : esc_html__('Paused', 'postvault'); ?>
                                        </span>
                                    </div>
                                </td>
                                <td class="pv-mono"><?php echo esc_html((string) $sch['recurrence']); ?></td>
                                <td class="pv-ltr-num"><?php echo esc_html((string) $sch['retention_keep']); ?> / <?php echo esc_html((string) $sch['retention_days']); ?>d</td>
                                <td><?php echo esc_html($sch['next_run_at'] ? I18n::format_date($sch['next_run_at']) : '-'); ?></td>
                                <td class="pv-actions-cell">
                                    <button type="button" class="pv-icon-btn pv-run-schedule-btn" data-id="<?php echo esc_attr((string) $sch['id']); ?>" title="<?php esc_attr_e('Run Now', 'postvault'); ?>">
                                        <i class="ri-play-circle-line"></i>
                                    </button>
                                    <button type="button" class="pv-icon-btn is-danger pv-delete-schedule-btn" data-id="<?php echo esc_attr((string) $sch['id']); ?>" title="<?php esc_attr_e('Delete Schedule', 'postvault'); ?>">
                                        <i class="ri-delete-bin-6-line"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
