<?php
/**
 * New Export / Migration configurator tab view with Dry-Run and live batch monitor.
 *
 * @package PostVault
 */

defined('ABSPATH') || exit;
?>
<form id="pv-export-form" class="pv-export-layout">
    <div class="pv-export-main">
        <!-- 1. Content Selection & Filters -->
        <div class="pv-card">
            <div class="pv-card-head">
                <div>
                    <h2><i class="ri-filter-3-line"></i> <?php esc_html_e('Content Scope & Filters', 'postvault'); ?></h2>
                    <p><?php esc_html_e('Select which post types, statuses, and filters to include in this migration package.', 'postvault'); ?></p>
                </div>
            </div>

            <div class="pv-field">
                <label for="pv-label"><?php esc_html_e('Backup Label (optional)', 'postvault'); ?></label>
                <input type="text" id="pv-label" name="label" class="pv-input" placeholder="<?php esc_attr_e('e.g. Pre-migration full blog backup', 'postvault'); ?>">
            </div>

            <div class="pv-field">
                <label><?php esc_html_e('Post Types', 'postvault'); ?></label>
                <div class="pv-chip-grid">
                    <?php foreach ($post_types as $pt) : ?>
                        <label class="pv-chip-check">
                            <input type="checkbox" name="post_types[]" value="<?php echo esc_attr($pt['slug']); ?>" <?php checked(in_array($pt['slug'], ['post', 'page'], true)); ?>>
                            <span class="pv-chip-box">
                                <span class="pv-chip-title"><?php echo esc_html($pt['label']); ?></span>
                                <span class="pv-chip-meta pv-ltr-num"><?php echo esc_html($pt['slug']); ?> (<?php echo esc_html((string) $pt['total']); ?>)</span>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="pv-field">
                <label><?php esc_html_e('Post Statuses', 'postvault'); ?></label>
                <div class="pv-inline-checks">
                    <?php
                    $status_list = [
                        'publish' => __('Published', 'postvault'),
                        'draft'   => __('Draft', 'postvault'),
                        'pending' => __('Pending Review', 'postvault'),
                        'private' => __('Private', 'postvault'),
                        'future'  => __('Scheduled', 'postvault'),
                    ];
                    foreach ($status_list as $st_key => $st_lbl) :
                    ?>
                        <label class="pv-check">
                            <input type="checkbox" name="post_statuses[]" value="<?php echo esc_attr($st_key); ?>" <?php checked($st_key === 'publish'); ?>>
                            <span><?php echo esc_html($st_lbl); ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="pv-grid-3">
                <div class="pv-field">
                    <label for="pv-date-from"><?php esc_html_e('From Date (Gregorian)', 'postvault'); ?></label>
                    <input type="date" id="pv-date-from" name="date_from" class="pv-input pv-ltr-input">
                </div>
                <div class="pv-field">
                    <label for="pv-date-to"><?php esc_html_e('To Date (Gregorian)', 'postvault'); ?></label>
                    <input type="date" id="pv-date-to" name="date_to" class="pv-input pv-ltr-input">
                </div>
                <div class="pv-field">
                    <label for="pv-search"><?php esc_html_e('Keyword Filter', 'postvault'); ?></label>
                    <input type="text" id="pv-search" name="search" class="pv-input" placeholder="<?php esc_attr_e('Optional keyword...', 'postvault'); ?>">
                </div>
            </div>

            <div class="pv-grid-2">
                <div class="pv-field">
                    <label for="pv-categories"><?php esc_html_e('Categories Filter', 'postvault'); ?></label>
                    <select id="pv-categories" name="category_ids[]" class="pv-select" multiple size="3">
                        <?php foreach ($categories as $cat) : ?>
                            <option value="<?php echo esc_attr((string) $cat['id']); ?>">
                                <?php echo esc_html($cat['name']); ?> (<?php echo esc_html((string) $cat['count']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pv-field">
                    <label for="pv-authors"><?php esc_html_e('Authors Filter', 'postvault'); ?></label>
                    <select id="pv-authors" name="author_ids[]" class="pv-select" multiple size="3">
                        <?php foreach ($authors as $author) : ?>
                            <option value="<?php echo esc_attr((string) $author['id']); ?>">
                                <?php echo esc_html($author['name']); ?> (<?php echo esc_html($author['login']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- 2. Relational & Metadata Inclusion -->
        <div class="pv-card">
            <div class="pv-card-head">
                <div>
                    <h2><i class="ri-database-2-line"></i> <?php esc_html_e('Included Data Layers', 'postvault'); ?></h2>
                    <p><?php esc_html_e('Choose every metadata layer to attach to exported articles.', 'postvault'); ?></p>
                </div>
            </div>
            <div class="pv-toggle-grid">
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Taxonomies', 'postvault'); ?></strong><small><?php esc_html_e('Categories, tags & custom taxonomies with hierarchy', 'postvault'); ?></small></span>
                    <input type="checkbox" name="include_taxonomies" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Authors Profile', 'postvault'); ?></strong><small><?php esc_html_e('Public author info (no password hashes)', 'postvault'); ?></small></span>
                    <input type="checkbox" name="include_authors" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Include Author Emails', 'postvault'); ?></strong><small><?php esc_html_e('Optional user_email field inside authors export', 'postvault'); ?></small></span>
                    <input type="checkbox" name="include_author_email" value="1"><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Comments (Threaded)', 'postvault'); ?></strong><small><?php esc_html_e('Export post comments with parent reply tree', 'postvault'); ?></small></span>
                    <input type="checkbox" name="include_comments" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('SEO Metadata', 'postvault'); ?></strong><small><?php esc_html_e('Normalized Yoast SEO & Rank Math meta tags', 'postvault'); ?></small></span>
                    <input type="checkbox" name="include_seo" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('ACF Custom Fields', 'postvault'); ?></strong><small><?php esc_html_e('Structured ACF fields & ACF image/gallery assets', 'postvault'); ?></small></span>
                    <input type="checkbox" name="include_acf" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('All Post Meta', 'postvault'); ?></strong><small><?php esc_html_e('Custom fields excluding internal WP locks', 'postvault'); ?></small></span>
                    <input type="checkbox" name="include_meta" value="1"><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Keep Original HTML', 'postvault'); ?></strong><small><?php esc_html_e('Preserve content_raw alongside rewritten content', 'postvault'); ?></small></span>
                    <input type="checkbox" name="keep_original_content" value="1" checked><span class="pv-switch"></span>
                </label>
            </div>
        </div>

        <!-- 3. Media Extraction & Smart URL Rewrite -->
        <div class="pv-card">
            <div class="pv-card-head">
                <div>
                    <h2><i class="ri-image-line"></i> <?php esc_html_e('Media Extraction & URL Rewriting', 'postvault'); ?></h2>
                    <p><?php esc_html_e('Extract featured images, inline content images, galleries, srcset variants, and CSS backgrounds.', 'postvault'); ?></p>
                </div>
            </div>

            <div class="pv-toggle-grid">
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Enable Media Extraction', 'postvault'); ?></strong><small><?php esc_html_e('Bundle media files inside archive media/ directory', 'postvault'); ?></small></span>
                    <input type="checkbox" name="include_media" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Featured Images', 'postvault'); ?></strong><small><?php esc_html_e('Post thumbnails & metadata', 'postvault'); ?></small></span>
                    <input type="checkbox" name="extract_featured" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('In-Content Images', 'postvault'); ?></strong><small><?php esc_html_e('src, data-src, data-lazy-src & picture tags', 'postvault'); ?></small></span>
                    <input type="checkbox" name="extract_content_images" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Srcset Responsive Variants', 'postvault'); ?></strong><small><?php esc_html_e('Include responsive image URLs from srcset', 'postvault'); ?></small></span>
                    <input type="checkbox" name="extract_srcset" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Galleries & Gutenberg Blocks', 'postvault'); ?></strong><small><?php esc_html_e('[gallery] shortcode, core/gallery, cover & WC gallery', 'postvault'); ?></small></span>
                    <input type="checkbox" name="extract_galleries" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('CSS Background Images', 'postvault'); ?></strong><small><?php esc_html_e('Inline background-image: url(...) references', 'postvault'); ?></small></span>
                    <input type="checkbox" name="extract_css_bg" value="1" checked><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Linked Files (PDF/Images)', 'postvault'); ?></strong><small><?php esc_html_e('Extract anchor href links pointing to media files', 'postvault'); ?></small></span>
                    <input type="checkbox" name="extract_linked_media" value="1"><span class="pv-switch"></span>
                </label>
                <label class="pv-switch-row">
                    <span><strong><?php esc_html_e('Download External Images', 'postvault'); ?></strong><small><?php esc_html_e('SSRF-protected remote image fetcher', 'postvault'); ?></small></span>
                    <input type="checkbox" name="download_external" value="1"><span class="pv-switch"></span>
                </label>
            </div>

            <div class="pv-divider"></div>

            <div class="pv-grid-3">
                <div class="pv-field">
                    <label for="pv-media-layout"><?php esc_html_e('Folder Organization', 'postvault'); ?></label>
                    <select id="pv-media-layout" name="media_layout" class="pv-select">
                        <option value="date"><?php esc_html_e('Year / Month (media/YYYY/MM/)', 'postvault'); ?></option>
                        <option value="flat"><?php esc_html_e('Flat (media/filename.ext)', 'postvault'); ?></option>
                        <option value="slug"><?php esc_html_e('By Post Slug (media/post-slug/)', 'postvault'); ?></option>
                    </select>
                </div>
                <div class="pv-field">
                    <label for="pv-media-variant"><?php esc_html_e('Resolution Mode', 'postvault'); ?></label>
                    <select id="pv-media-variant" name="media_variant_mode" class="pv-select">
                        <option value="referenced"><?php esc_html_e('Exact Referenced Files', 'postvault'); ?></option>
                        <option value="original"><?php esc_html_e('Prefer Full Original Image', 'postvault'); ?></option>
                    </select>
                </div>
                <div class="pv-field">
                    <label for="pv-rewrite-base"><?php esc_html_e('Target Media Base URL / Path', 'postvault'); ?></label>
                    <input type="text" id="pv-rewrite-base" name="rewrite_media_base" class="pv-input pv-ltr-input" value="/media/" placeholder="/uploads/blog/ or {{MEDIA_BASE}}/">
                </div>
            </div>

            <label class="pv-check">
                <input type="checkbox" name="rewrite_urls" value="1" checked>
                <span><?php esc_html_e('Rewrite image URLs inside exported HTML, srcset, CSS, and Markdown to match Target Media Base', 'postvault'); ?></span>
            </label>
        </div>

        <!-- 4. Output Formats & Performance -->
        <div class="pv-card">
            <div class="pv-card-head">
                <div>
                    <h2><i class="ri-stack-line"></i> <?php esc_html_e('Export Formats & Performance', 'postvault'); ?></h2>
                    <p><?php esc_html_e('Select one or more output profiles to bundle inside the ZIP package.', 'postvault'); ?></p>
                </div>
            </div>

            <div class="pv-chip-grid">
                <?php
                $format_defs = [
                    'json'     => ['JSON', __('Structured + schema', 'postvault'), true],
                    'sql'      => ['SQL', __('MySQL utf8mb4 schema + data', 'postvault'), true],
                    'csv'      => ['CSV', __('Excel UTF-8 BOM sheets', 'postvault'), true],
                    'html'     => ['HTML', __('Standalone article pages', 'postvault'), true],
                    'markdown' => ['Markdown', __('YAML frontmatter .md', 'postvault'), true],
                    'wxr'      => ['WXR XML', __('WordPress import format', 'postvault'), false],
                ];
                foreach ($format_defs as $fkey => $fmeta) :
                ?>
                    <label class="pv-chip-check">
                        <input type="checkbox" name="formats[]" value="<?php echo esc_attr($fkey); ?>" <?php checked($fmeta[2]); ?>>
                        <span class="pv-chip-box">
                            <span class="pv-chip-title pv-ltr-num"><?php echo esc_html($fmeta[0]); ?></span>
                            <span class="pv-chip-meta"><?php echo esc_html($fmeta[1]); ?></span>
                        </span>
                    </label>
                <?php endforeach; ?>
            </div>

            <div class="pv-grid-3 pv-mt-16">
                <div class="pv-field">
                    <label for="pv-batch-size"><?php esc_html_e('Posts Batch Size', 'postvault'); ?></label>
                    <input type="number" id="pv-batch-size" name="batch_size" class="pv-input pv-ltr-input" value="<?php echo esc_attr((string) $settings['default_batch_size']); ?>" min="5" max="200">
                </div>
                <div class="pv-field">
                    <label for="pv-media-batch-size"><?php esc_html_e('Media Batch Size', 'postvault'); ?></label>
                    <input type="number" id="pv-media-batch-size" name="media_batch_size" class="pv-input pv-ltr-input" value="<?php echo esc_attr((string) $settings['default_media_batch_size']); ?>" min="5" max="100">
                </div>
                <div class="pv-field">
                    <label for="pv-sql-prefix"><?php esc_html_e('SQL Table Prefix', 'postvault'); ?></label>
                    <input type="text" id="pv-sql-prefix" name="sql_table_prefix" class="pv-input pv-ltr-input" value="pv_" maxlength="20">
                </div>
            </div>

            <div class="pv-inline-checks">
                <label class="pv-check">
                    <input type="checkbox" name="include_importer_kit" value="1" checked>
                    <span><?php esc_html_e('Include standalone PHP Importer SDK inside archive', 'postvault'); ?></span>
                </label>
                <label class="pv-check">
                    <input type="checkbox" name="include_per_post_json" value="1">
                    <span><?php esc_html_e('Also export individual JSON file per article', 'postvault'); ?></span>
                </label>
            </div>
        </div>
    </div>

    <!-- Sticky Action & Progress Sidebar -->
    <aside class="pv-export-side">
        <div class="pv-card pv-sticky-card">
            <h2><i class="ri-play-circle-line"></i> <?php esc_html_e('Run Migration Export', 'postvault'); ?></h2>
            <p class="pv-muted"><?php esc_html_e('Audit content first with Dry-Run or start the resumable batch export immediately.', 'postvault'); ?></p>

            <div class="pv-side-actions">
                <button type="button" id="pv-btn-dry-run" class="pv-btn pv-btn-outline pv-btn-block">
                    <i class="ri-search-eye-line"></i>
                    <span><?php esc_html_e('Dry-Run Preview & Audit', 'postvault'); ?></span>
                </button>
                <button type="submit" id="pv-btn-start-export" class="pv-btn pv-btn-primary pv-btn-block pv-btn-lg">
                    <i class="ri-download-cloud-2-line"></i>
                    <span><?php esc_html_e('Start Export Package', 'postvault'); ?></span>
                </button>
            </div>

            <div id="pv-progress-box" class="pv-progress-box" hidden>
                <div class="pv-progress-head">
                    <strong id="pv-progress-phase"><?php esc_html_e('Preparing...', 'postvault'); ?></strong>
                    <span id="pv-progress-pct" class="pv-ltr-num">0%</span>
                </div>
                <div class="pv-progress-track">
                    <div id="pv-progress-bar" class="pv-progress-bar" style="width: 0%"></div>
                </div>
                <div class="pv-progress-stats">
                    <div><span><?php esc_html_e('Posts', 'postvault'); ?></span><strong id="pv-stat-posts" class="pv-ltr-num">0/0</strong></div>
                    <div><span><?php esc_html_e('Media', 'postvault'); ?></span><strong id="pv-stat-media" class="pv-ltr-num">0/0</strong></div>
                    <div><span><?php esc_html_e('Missing', 'postvault'); ?></span><strong id="pv-stat-missing" class="pv-ltr-num">0</strong></div>
                </div>
                <div class="pv-progress-controls">
                    <button type="button" id="pv-btn-pause" class="pv-btn pv-btn-sm pv-btn-outline">
                        <i class="ri-pause-line"></i><span><?php esc_html_e('Pause', 'postvault'); ?></span>
                    </button>
                    <button type="button" id="pv-btn-resume" class="pv-btn pv-btn-sm pv-btn-primary" hidden>
                        <i class="ri-play-line"></i><span><?php esc_html_e('Resume', 'postvault'); ?></span>
                    </button>
                    <button type="button" id="pv-btn-cancel" class="pv-btn pv-btn-sm pv-btn-danger">
                        <i class="ri-stop-circle-line"></i><span><?php esc_html_e('Cancel', 'postvault'); ?></span>
                    </button>
                </div>
                <div id="pv-complete-box" class="pv-complete-box" hidden></div>
            </div>

            <div id="pv-dry-run-box" class="pv-dry-run-box" hidden></div>
        </div>
    </aside>
</form>
