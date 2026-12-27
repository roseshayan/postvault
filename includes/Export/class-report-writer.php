<?php
/**
 * Generates report.json and self-contained styled report.html for each export archive.
 *
 * @package PostVault\Export
 */

namespace PostVault\Export;

use PostVault\Jalali;

defined('ABSPATH') || exit;

final class ReportWriter
{
    /**
     * @param array<string,mixed> $summary
     * @param array<int,array<string,mixed>> $media_rows
     */
    public function write(string $job_dir, array $summary, array $media_rows, bool $is_rtl = true): void
    {
        $issues = [];
        foreach ($media_rows as $m) {
            if (in_array((string) $m['status'], ['missing', 'skipped'], true)) {
                $issues[] = [
                    'id'            => (int) $m['id'],
                    'status'        => (string) $m['status'],
                    'source_url'    => (string) $m['source_url'],
                    'reason'        => (string) $m['error_reason'],
                    'referenced_by' => $m['referenced_by'] ?? [],
                ];
            }
        }

        $report = [
            'generated_at_gmt' => gmdate('c'),
            'plugin_version'   => POSTVAULT_VERSION,
            'summary'          => $summary,
            'media_issues'     => $issues,
        ];

        file_put_contents(
            $job_dir . '/report.json',
            (string) wp_json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        file_put_contents(
            $job_dir . '/report.html',
            $this->render_html($report, $is_rtl)
        );
    }

    /**
     * @param array<string,mixed> $report
     */
    private function render_html(array $report, bool $is_rtl): string
    {
        $s = $report['summary'];
        $dir = $is_rtl ? 'rtl' : 'ltr';
        $lang = $is_rtl ? 'fa' : 'en';
        $title = $is_rtl ? 'گزارش بکاپ و مهاجرت PostVault' : 'PostVault Export Report';

        $rows = '';
        foreach ($report['media_issues'] as $issue) {
            $status = htmlspecialchars((string) $issue['status'], ENT_QUOTES, 'UTF-8');
            $url = htmlspecialchars((string) $issue['source_url'], ENT_QUOTES, 'UTF-8');
            $reason = htmlspecialchars((string) $issue['reason'], ENT_QUOTES, 'UTF-8');
            $refs = htmlspecialchars(implode(', ', (array) $issue['referenced_by']), ENT_QUOTES, 'UTF-8');
            $badge_cls = $status === 'missing' ? 'badge-error' : 'badge-warn';
            $rows .= "<tr><td><span class=\"badge {$badge_cls}\">{$status}</span></td><td class=\"mono\">{$url}</td><td>{$reason}</td><td>{$refs}</td></tr>\n";
        }
        if ($rows === '') {
            $empty_msg = $is_rtl ? 'هیچ تصویر مفقود یا رد شده‌ای وجود ندارد.' : 'No missing or skipped media items found.';
            $rows = "<tr><td colspan=\"4\" class=\"empty\">{$empty_msg}</td></tr>";
        }

        $lbl_posts = $is_rtl ? 'مقالات خروجی گرفته‌شده' : 'Exported Posts';
        $lbl_copied = $is_rtl ? 'تصاویر کپی‌شده' : 'Media Copied';
        $lbl_dedup = $is_rtl ? 'حذف تکراری (SHA-256)' : 'Deduplicated';
        $lbl_missing = $is_rtl ? 'مفقود / رد شده' : 'Missing / Skipped';
        $lbl_bytes = $is_rtl ? 'حجم رسانه' : 'Media Size';
        $lbl_time = $is_rtl ? 'زمان اجرا' : 'Duration';
        $lbl_issues = $is_rtl ? 'گزارش وضعیت تصاویر دارای خطا یا رد شده' : 'Missing & Skipped Media Items';
        $lbl_status = $is_rtl ? 'وضعیت' : 'Status';
        $lbl_url = $is_rtl ? 'آدرس اصلی' : 'Source URL';
        $lbl_reason = $is_rtl ? 'دلیل' : 'Reason';
        $lbl_refs = $is_rtl ? 'شناسه مقالات' : 'Post IDs';

        $media_bytes = Jalali::format_bytes((int) ($s['media_bytes'] ?? 0));
        $duration = round((float) ($s['duration_seconds'] ?? 0), 2) . 's';
        $posts_c = (int) ($s['posts_count'] ?? 0);
        $copied_c = (int) ($s['media_copied'] ?? 0);
        $dedup_c = (int) ($s['media_deduped'] ?? 0);
        $miss_c = (int) ($s['media_missing'] ?? 0) + (int) ($s['media_skipped'] ?? 0);

        return <<<HTML
<!DOCTYPE html>
<html lang="{$lang}" dir="{$dir}">
<head>
  <meta charset="UTF-8">
  <title>{$title}</title>
  <style>
    body { font-family: Tahoma, system-ui, sans-serif; background: #f1f5f9; color: #0f172a; margin: 0; padding: 24px; line-height: 1.6; }
    .wrap { max-width: 1024px; margin: 0 auto; background: #fff; border-radius: 12px; padding: 28px; box-shadow: 0 2px 12px rgba(15,23,42,.06); }
    h1 { margin: 0 0 8px; font-size: 22px; color: #0f766e; }
    .sub { color: #64748b; font-size: 13px; margin-bottom: 24px; }
    .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 28px; }
    .card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; background: #f8fafc; }
    .card .val { font-size: 22px; font-weight: 700; color: #0f172a; }
    .card .lbl { font-size: 12px; color: #64748b; }
    table { width: 100%; border-collapse: collapse; font-size: 13px; }
    th, td { border: 1px solid #e2e8f0; padding: 10px; text-align: start; word-break: break-word; }
    th { background: #f1f5f9; }
    .mono { font-family: monospace; font-size: 12px; direction: ltr; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 99px; font-size: 11px; font-weight: 700; }
    .badge-error { background: #fee2e2; color: #b91c1c; }
    .badge-warn { background: #fef3c7; color: #b45309; }
    .empty { text-align: center; color: #0f766e; padding: 20px; }
  </style>
</head>
<body>
  <div class="wrap">
    <h1>{$title}</h1>
    <div class="sub">PostVault v{$report['plugin_version']} | {$report['generated_at_gmt']}</div>
    <div class="grid">
      <div class="card"><div class="val">{$posts_c}</div><div class="lbl">{$lbl_posts}</div></div>
      <div class="card"><div class="val">{$copied_c}</div><div class="lbl">{$lbl_copied}</div></div>
      <div class="card"><div class="val">{$dedup_c}</div><div class="lbl">{$lbl_dedup}</div></div>
      <div class="card"><div class="val">{$miss_c}</div><div class="lbl">{$lbl_missing}</div></div>
      <div class="card"><div class="val">{$media_bytes}</div><div class="lbl">{$lbl_bytes}</div></div>
      <div class="card"><div class="val">{$duration}</div><div class="lbl">{$lbl_time}</div></div>
    </div>
    <h2>{$lbl_issues}</h2>
    <table>
      <thead><tr><th>{$lbl_status}</th><th>{$lbl_url}</th><th>{$lbl_reason}</th><th>{$lbl_refs}</th></tr></thead>
      <tbody>{$rows}</tbody>
    </table>
  </div>
</body>
</html>
HTML;
    }
}
