<?php
declare(strict_types=1);

/**
 * Instance-specific appearance. No external files, fonts, libraries or network requests
 * at render time. Only colors are themed; weather-warning severity colors stay separate.
 */
trait DWDWeatherTheme
{
    private function dwThemeMode(): string
    {
        return strtolower(trim((string)$this->setting('DW_UI_THEME'))) === 'light' ? 'light' : 'dark';
    }

    private function dwThemeAccent(): string
    {
        $raw = strtoupper(trim((string)$this->setting('DW_UI_ACCENT')));
        // Symcon SelectColor returns an HTML hex string; invalid values are ignored.
        if (preg_match('/^#?[A-F0-9]{6}$/D', $raw) !== 1) return '#E3BB75';
        return '#' . ltrim($raw, '#');
    }

    private function dwThemeBlend(string $base, string $other, float $part): string
    {
        $part = max(0.0, min(1.0, $part));
        $channels = [];
        for ($i=1; $i<7; $i+=2) {
            $channels[] = (int)round(hexdec(substr($base, $i, 2)) * (1-$part)
                + hexdec(substr($other, $i, 2)) * $part);
        }
        return sprintf('#%02X%02X%02X', ...$channels);
    }

    private function dwThemeLuminance(string $hex): float
    {
        $linear = [];
        for ($i=1; $i<7; $i+=2) {
            $value = hexdec(substr($hex, $i, 2)) / 255;
            $linear[] = $value <= 0.04045 ? $value / 12.92 : pow(($value+0.055)/1.055, 2.4);
        }
        return $linear[0]*0.2126 + $linear[1]*0.7152 + $linear[2]*0.0722;
    }

    private function dwThemeContrast(string $a, string $b): float
    {
        $l1=$this->dwThemeLuminance($a);
        $l2=$this->dwThemeLuminance($b);
        return (max($l1,$l2)+.05)/(min($l1,$l2)+.05);
    }

    /** Accessible ink, even if a very bright or very dark custom accent was chosen. */
    private function dwThemeAccentInk(string $accent, string $surface): string
    {
        if ($this->dwThemeContrast($accent, $surface) >= 4.5) return $accent;
        $target = $this->dwThemeLuminance($surface) > .3 ? '#111827' : '#FFFFFF';
        for ($i=1; $i<=20; $i++) {
            $candidate = $this->dwThemeBlend($accent,$target,$i/20);
            if ($this->dwThemeContrast($candidate,$surface) >= 4.5) return $candidate;
        }
        return $target;
    }

    /** CSS rules only (no <style> wrapper) for SDK and independent HTML tiles. */
    private function dwThemeCSSRules(): string
    {
        $light = $this->dwThemeMode()==='light';
        $accent = $this->dwThemeAccent();
        $page = $light ? '#F4F7FA' : '#0C0E11';
        $panel = $light ? '#FFFFFF' : '#1A1D22';
        $subtle = $light ? '#EDF2F7' : '#29251D';
        $border = $light ? '#D5DEE8' : '#514833';
        $text = $light ? '#243245' : '#ECEEF2';
        $muted = $light ? '#536576' : '#A8B3C0';
        $axis = $light ? '#F7F9FC' : '#121418';
        $ink = $this->dwThemeAccentInk($accent, $panel);
        $inkOnPage = $this->dwThemeAccentInk($accent,$page);
        $tint = $this->dwThemeBlend($panel,$accent,$light ? .12 : .15);
        $accentBorder=$this->dwThemeBlend($border,$accent,.40);
        $css = ':root,html,body,.dwm,.dwx{' .
            '--dwd-accent:'.$accent.';--dwd-accent-ink:'.$ink.';' .
            '--dwd-accent-page:'.$inkOnPage.';--dwd-accent-tint:'.$tint.';' .
            '--dwd-accent-border:'.$accentBorder.';--dwd-page:'.$page.';' .
            '--dwd-panel:'.$panel.';--dwd-subtle:'.$subtle.';' .
            '--dwd-border:'.$border.';--dwd-text:'.$text.';' .
            '--dwd-muted:'.$muted.';--dwd-axis-bg:'.$axis.';' .
            'color-scheme:'.($light?'light':'dark').';}' . "\n";
        if ($light) {
            static $lightStyles = null;
            if ($lightStyles === null) {
                $lightStyles = file_get_contents(__DIR__ . '/LightTheme.css');
                if ($lightStyles === false) $lightStyles = '';
            }
            $css .= '.dwm-card:not(.dwm-warning-card),.dwm-week-feature{' .
                'background:var(--dwd-panel);border-color:var(--dwd-border);color:var(--dwd-text)}' . "\n" .
                '.dwm-card:not(.dwm-warning-card):hover{' .
                'background:var(--dwd-subtle);border-color:var(--dwd-accent-border)}' . "\n";
            $css .= "html,body{background:var(--dwd-page);color:var(--dwd-text)}\n" .
                '.dwx{background:var(--dwd-panel);color:var(--dwd-text);border-color:var(--dwd-border);}' . "\n" .
                $lightStyles . "\n";
            // High-contrast accents and notices against white tile surfaces.
            $css .= '.dwm-card.dwm-warning-card{background:var(--dwd-panel);color:var(--dwd-text)}' . "\n" .
                '.dwm-card.dwm-warning-card.dwm-level0 .dwm-metric{color:#18724A}' . "\n" .
                '.dwm-card.dwm-warning-card.dwm-level2 .dwm-metric{color:#286C9B}' . "\n" .
                '.dwm-card.dwm-warning-card.dwm-level3 .dwm-metric{color:#915C16}' . "\n" .
                '.dwm-card.dwm-warning-card.dwm-level4 .dwm-metric{color:#AD373B}' . "\n" .
                '.dwm-card.dwm-warning-card.dwm-level5 .dwm-metric{color:#A63B70}' . "\n" .
                '.dwx-week-rainrisk .dwx-week-num,.dwx-hours-metric.blue strong{color:#24668D}' . "\n" .
                '.dwx-week-ghi .dwx-week-num{color:#74571E}' . "\n" .
                '.dwx-week-icon.is-rain svg,.dwx-week-icon.is-cloud svg,.dwx-week-icon.is-fog svg{' .
                'stroke:#687E91}' . "\n" .
                '.dwx-pvr-primary.is-main strong{color:var(--dwd-accent-ink)}' . "\n" .
                '.dwx-pvr-primary.is-ahead strong{color:#126A4C}' . "\n" .
                '.dwx-pvr-primary.is-behind strong{color:#934B1E}' . "\n" .
                '.dwx-pvr-status:not(.is-partial){background:#EAF6EE;color:#1F663D;border-color:#76BB92}' . "\n" .
                '.dwx-pvr-banner{background:#FFF7EB;color:#785019;border-color:#CDA66D}' . "\n" .
                '.dwx-pvr-banner.is-error{background:#FDEFEF;color:#8E3434;border-color:#C98B8B}' . "\n" .
                '.dwx-pvr-setup{background:#FFF8EC;color:#77501D}' . "\n" .
                '.dwx-pvr-setup strong,.dwx-pvr-setup code{color:#74521A}' . "\n";
            // Reinstate the actual DWD warning severity colors after neutral rules.
            $css .= '.dwx-warnings-state{border-left:3px solid var(--dwx-warn-accent)}' . "\n" .
                '.dwx-warnings-entry{border-left:3px solid var(--dwx-warn-accent)}' . "\n" .
                '.dwx-warnings-state-active,.dwx-warnings-state-error,.dwx-warnings-state-clear{' .
                'background:var(--dwx-warn-tint);color:#F7F9FC}' . "\n" .
                '.dwx-warnings-state-active .dwx-warnings-eyebrow,.dwx-warnings-state-active .dwx-warnings-state-body p,' .
                '.dwx-warnings-state-clear .dwx-warnings-eyebrow,.dwx-warnings-state-clear .dwx-warnings-state-body p,' .
                '.dwx-warnings-state-error .dwx-warnings-eyebrow,.dwx-warnings-state-error .dwx-warnings-state-body p{' .
                'color:#E9EEF4}' . "\n" .
                '.dwx-warnings-state-active strong,.dwx-warnings-state-clear strong,.dwx-warnings-state-error strong{color:#FFFFFF}' . "\n" .
                '.dwx-chart-scroll svg text,.dwx-mc-scroll svg text,.dwx-pvr-chart svg text{' .
                'fill:#536576!important}' . "\n";
        }
        $css .= <<<CSS
/* Mode and accent: navigation and buttons (weather warning level colors are not themed). */
.dwm {background:var(--dwd-page);color:var(--dwd-text)}
.dwm-heading,.dwm-title,.dwm-metric,.dwm-detailtitle {color:var(--dwd-text)}
.dwm-description,.dwm-open,.dwm-unit,.dwm-meta,.dwm-bottom,.dwm-foot{color:var(--dwd-muted)}
.dwm-card:not(.dwm-warning-card):hover{border-color:var(--dwd-accent-border)}
.dwm-week-feature .dwm-week-embed>.dwx{background:transparent!important}
.dwm-symbol,.dwm-week-feature .dwm-week-open{background:var(--dwd-accent-tint);color:var(--dwd-accent-ink);border-color:var(--dwd-accent-border)}
.dwm-tab,.dwm-back,.dwm-empty{background:var(--dwd-panel);color:var(--dwd-text);border-color:var(--dwd-border)}
.dwm-tab:hover,.dwm-back:hover{background:var(--dwd-subtle)}
.dwm-tab.active,.dwm-action,.dwm-week-feature .dwm-week-open:hover{background:var(--dwd-accent-tint);border-color:var(--dwd-accent-border);color:var(--dwd-accent-ink)}
.dwm-arrow,.dwm-brand{color:var(--dwd-accent-page)}
.dwm-spark polyline{stroke:var(--dwd-accent-ink)!important}
.dwm-card:not(.dwm-warning-card) .dwm-symbol{color:var(--dwd-accent-ink)}
.dwm-empty{border-style:dashed}
.dwx-refresh,.dwx-action-form button,.dwx-week-open,.dwx-pvcp-quality.is-ok:focus-visible{accent-color:var(--dwd-accent-ink)}
.dwx-refresh,.dwx-mcv2 .dwx-refresh{color:var(--dwd-accent-ink);background:var(--dwd-accent-tint);border-color:var(--dwd-accent-border)}
.dwx-week-emblem,.dwx-hours-emblem,.dwx-pvf-icon,.dwx-mc-emblem,.dwx-pvr-emblem{
 color:var(--dwd-accent-ink);background:var(--dwd-accent-tint);border-color:var(--dwd-accent-border)}
.dwx-pvf-hero strong,.dwx-pvf-hero strong small{color:var(--dwd-accent-ink)}
.dwx-pvf-hero{background:var(--dwd-accent-tint)}
.dwx-week-extra summary::before,.dwx-week-value .dwx-week-miniicon{color:var(--dwd-accent-ink)}
.dwx-pvf-params,.dwx-pvr .dwx-pvr-accent,.dwx-hourly .dwx-hours-toptemp{color:var(--dwd-accent-ink)}
.dwx a:not(.dwx-warning a),.dwx-footer a{color:var(--dwd-accent-ink)}
.dwx :is(button,summary,a):focus-visible,.dwm :is(button,a):focus-visible{outline:2px solid var(--dwd-accent-ink);outline-offset:2px}
.dwx-chart-scroll,.dwx-mc-scroll,.dwx-hourtable{scrollbar-color:var(--dwd-accent-border) var(--dwd-subtle)}
.dwd-zoom{background:var(--dwd-panel)!important;color:var(--dwd-text)!important;border-color:var(--dwd-border)!important}
.dwd-zoom-head,.dwd-zoom-reading{background:var(--dwd-subtle)!important;border-color:var(--dwd-border)!important;color:var(--dwd-text)!important}
.dwd-zoom-reading-value{background:var(--dwd-panel)!important;border-color:var(--dwd-border)!important;color:var(--dwd-text)!important}
.dwd-zoom-reading-number,.dwd-zoom-reading b{color:var(--dwd-accent-ink)!important}
.dwd-zoom-reading-label,.dwd-zoom-reading-unit,.dwd-zoom-help{color:var(--dwd-muted)!important}
.dwd-zoom-close{background:var(--dwd-accent-tint)!important;color:var(--dwd-accent-ink)!important;border-color:var(--dwd-accent-border)!important}
.dwd-zoom-scroller{background:var(--dwd-axis-bg)!important}
.dwd-zoom .dwd-axis-fixed{background:var(--dwd-axis-bg)!important;border:0!important}
CSS;
        return $css;
    }

    private function dwThemeStyleTag(): string
    {
        return '<style data-dwd-theme="1">' . $this->dwThemeCSSRules() . '</style>';
    }

    /**
     * Theme-only updates can recolor existing WebContent variables immediately.
     * No PV learning reset, no cache invalidation and no new weather fetch needed.
     */
    private function dwRethemeCachedTiles(): void
    {
        foreach (['DWD_KACHEL_7T','DWD_KACHEL_24H','DWD_KACHEL_WARN',
                  'DWD_KACHEL_PV','DWD_KACHEL_MODELLE','DWD_KACHEL_PV_IST',
                  'DWD_KACHEL_PV_LEISTUNG_24H'] as $ident) {
            $id = @IPS_GetObjectIDByIdent($ident, $this->InstanceID);
            if ($id === false) continue;
            $html = (string)GetValue((int)$id);
            if ($html === '' || !str_contains($html, 'dwx')) continue;
            // The marker is controlled by our module and cannot come from user input.
            $old = preg_replace('~<style data-dwd-theme="1">.*?</style>~s', '', $html);
            if (!is_string($old)) continue;
            $updated = $old . "\n" . $this->dwThemeStyleTag();
            if ($updated !== $html) $this->dwSetIfDifferent((int)$id, $updated);
        }
    }
}
