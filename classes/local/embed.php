<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_trackedvideo\local;

/**
 * Reads the iframe embed code a teacher pasted and rebuilds a safe iframe from it.
 *
 * Only the src (an https URL on a host the administrator allows), the title, the allow list
 * (known player features only), the referrer policy and the width/height ratio are kept. Every other
 * element in the pasted code (wrappers, scripts) and every other attribute (event handlers, srcdoc,
 * style) is discarded: the page never prints the pasted code, only the iframe rebuilt here.
 *
 * @package    mod_trackedvideo
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embed {
    /** @var int Longest embed code accepted, in characters. */
    public const MAX_LENGTH = 5000;

    /** @var string[] Permissions-policy features an embedded player may be given. */
    public const ALLOWED_FEATURES = [
        'accelerometer', 'autoplay', 'clipboard-write', 'encrypted-media', 'fullscreen', 'gyroscope',
        'picture-in-picture', 'web-share',
    ];

    /** @var string[] Referrer policies kept from the pasted code (none that sends more than the browser default). */
    public const REFERRER_POLICIES = [
        'no-referrer', 'origin', 'origin-when-cross-origin', 'same-origin', 'strict-origin',
        'strict-origin-when-cross-origin',
    ];

    /** @var float Height as a percentage of width when the code gives no usable size (16:9). */
    public const DEFAULT_RATIO = 56.25;

    /**
     * The administrator's allowed hosts, one per line; "*.example.com" allows every subdomain.
     *
     * @return string[] Lower-case host patterns.
     */
    public static function allowed_hosts(): array {
        $raw = (string)get_config('mod_trackedvideo', 'allowedhosts');
        $hosts = [];
        foreach (preg_split('/[\r\n,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            $line = strtolower(trim($line));
            // Forgive a scheme or a path typed by the administrator.
            $line = preg_replace('~^[a-z]+://~', '', $line);
            $line = preg_replace('~[/?#].*$~', '', $line);
            if ($line !== '' && preg_match('/^(\*\.)?[a-z0-9.-]+$/', $line)) {
                $hosts[] = $line;
            }
        }
        return array_values(array_unique($hosts));
    }

    /**
     * Whether a host matches one of the allowed host patterns.
     *
     * @param string $host Lower-case host name.
     * @param string[] $patterns Patterns from allowed_hosts().
     * @return bool
     */
    public static function host_allowed(string $host, array $patterns): bool {
        foreach ($patterns as $pattern) {
            if (str_starts_with($pattern, '*.')) {
                $domain = substr($pattern, 1);
                if (str_ends_with($host, $domain) && strlen($host) > strlen($domain)) {
                    return true;
                }
            } else if ($host === $pattern) {
                return true;
            }
        }
        return false;
    }

    /**
     * Parse embed code: an iframe element (possibly wrapped in other markup) or a bare https URL.
     *
     * @param string $code The pasted code.
     * @param string[]|null $allowedhosts Host patterns; null reads the site setting.
     * @return array{error: ?string, errorparam: ?string, src: ?string, title: ?string, allow: string,
     *     referrerpolicy: ?string, ratio: float, discarded: int, provider: string}
     *     error is a mod_trackedvideo string key when the code cannot be used; discarded counts the
     *     elements other than the iframe that were dropped; provider is the player API the page can read
     *     playback from (playback::provider()), '' for none.
     */
    public static function parse(string $code, ?array $allowedhosts = null): array {
        $result = [
            'error' => null,
            'errorparam' => null,
            'src' => null,
            'title' => null,
            'allow' => implode('; ', ['autoplay', 'encrypted-media', 'fullscreen', 'picture-in-picture']),
            'referrerpolicy' => null,
            'ratio' => self::DEFAULT_RATIO,
            'discarded' => 0,
            'provider' => '',
        ];
        $code = trim($code);
        if ($code === '') {
            $result['error'] = 'embederror_empty';
            return $result;
        }
        if (\core_text::strlen($code) > self::MAX_LENGTH) {
            $result['error'] = 'embederror_toolong';
            $result['errorparam'] = (string)self::MAX_LENGTH;
            return $result;
        }

        if (!str_contains($code, '<')) {
            $src = $code;
        } else {
            $iframe = self::find_iframe($code, $result);
            if (!$iframe) {
                return $result;
            }
            $src = trim($iframe->getAttribute('src'));
            $title = trim(preg_replace('/\s+/u', ' ', $iframe->getAttribute('title')));
            if ($title !== '') {
                $result['title'] = \core_text::substr(clean_param($title, PARAM_TEXT), 0, 255);
            }
            if ($iframe->hasAttribute('allow')) {
                $result['allow'] = self::clean_allow($iframe->getAttribute('allow'));
            }
            $policy = strtolower(trim($iframe->getAttribute('referrerpolicy')));
            if (in_array($policy, self::REFERRER_POLICIES, true)) {
                $result['referrerpolicy'] = $policy;
            }
            $width = trim($iframe->getAttribute('width'));
            $height = trim($iframe->getAttribute('height'));
            if (preg_match('/^\d{2,5}(px)?$/', $width) && preg_match('/^\d{2,5}(px)?$/', $height)) {
                $ratio = (int)$height / (int)$width * 100;
                if ($ratio >= 20 && $ratio <= 200) {
                    $result['ratio'] = round($ratio, 4);
                }
            }
        }

        $checked = self::check_src($src, $allowedhosts ?? self::allowed_hosts());
        if ($checked['error']) {
            $result['error'] = $checked['error'];
            $result['errorparam'] = $checked['errorparam'];
            return $result;
        }
        $result['src'] = $checked['src'];
        $result['provider'] = playback::provider($checked['src']);
        return $result;
    }

    /**
     * Find the single iframe in a fragment of HTML.
     *
     * @param string $code The pasted code.
     * @param array $result Result array; error and discarded are set here.
     * @return \DOMElement|null
     */
    private static function find_iframe(string $code, array &$result): ?\DOMElement {
        $doc = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadHTML(
            '<?xml encoding="utf-8"?><!DOCTYPE html><html><body>' . $code . '</body></html>',
            LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $body = $loaded ? $doc->getElementsByTagName('body')->item(0) : null;
        if (!$body) {
            $result['error'] = 'embederror_noiframe';
            return null;
        }
        $iframes = [];
        $others = 0;
        foreach ($doc->getElementsByTagName('*') as $element) {
            $name = strtolower($element->nodeName);
            if ($name === 'iframe') {
                $iframes[] = $element;
            } else if (!in_array($name, ['html', 'head', 'body'], true)) {
                $others++;
            }
        }
        if (count($iframes) === 0) {
            $result['error'] = 'embederror_noiframe';
            return null;
        }
        if (count($iframes) > 1) {
            $result['error'] = 'embederror_manyiframes';
            return null;
        }
        $result['discarded'] = $others;
        return $iframes[0];
    }

    /**
     * Keep the known features of an allow attribute, as bare feature names, and always allow fullscreen.
     *
     * @param string $allow The attribute value.
     * @return string
     */
    public static function clean_allow(string $allow): string {
        $features = [];
        foreach (explode(';', $allow) as $directive) {
            $parts = preg_split('/\s+/', trim($directive), 2);
            $feature = strtolower($parts[0] ?? '');
            if (in_array($feature, self::ALLOWED_FEATURES, true)) {
                $features[$feature] = $feature;
            }
        }
        $features['fullscreen'] = 'fullscreen';
        return implode('; ', array_values($features));
    }

    /**
     * Check a source URL: https, no credentials, an allowed host.
     *
     * @param string $src The URL.
     * @param string[] $allowedhosts Host patterns.
     * @return array{error: ?string, errorparam: ?string, src: ?string}
     */
    public static function check_src(string $src, array $allowedhosts): array {
        $src = trim($src);
        if (str_starts_with($src, '//')) {
            $src = 'https:' . $src;
        }
        $parts = @parse_url($src);
        if (
            $src === '' || !$parts || empty($parts['host']) || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && (int)$parts['port'] !== 443) || preg_match('/[\s<>"\'\x60\\\\]/', $src)
        ) {
            return ['error' => 'embederror_nothttps', 'errorparam' => null, 'src' => null];
        }
        $host = strtolower($parts['host']);
        if (!$allowedhosts) {
            return ['error' => 'embederror_nohosts', 'errorparam' => null, 'src' => null];
        }
        if (!self::host_allowed($host, $allowedhosts)) {
            return ['error' => 'embederror_host', 'errorparam' => $host, 'src' => null];
        }
        if (clean_param($src, PARAM_URL) === '') {
            return ['error' => 'embederror_nothttps', 'errorparam' => null, 'src' => null];
        }
        return ['error' => null, 'errorparam' => null, 'src' => $src];
    }

    /**
     * Template context for the player, or for the message shown instead of it.
     *
     * @param string $code The stored embed code.
     * @param string $fallbacktitle Accessible title when the code has none (the activity name).
     * @param int $start Seconds to start the video at (resuming); 0 for the video's own start.
     * @return array
     */
    public static function export_for_template(string $code, string $fallbacktitle, int $start = 0): array {
        $parsed = self::parse($code);
        if ($parsed['error']) {
            return [
                'hasplayer' => false,
                'error' => get_string($parsed['error'], 'mod_trackedvideo', $parsed['errorparam']),
            ];
        }
        return [
            'hasplayer' => true,
            'src' => self::player_src($parsed['src'], $parsed['provider'], $start),
            'provider' => $parsed['provider'],
            'title' => $parsed['title'] ?? $fallbacktitle,
            'allow' => $parsed['allow'],
            'referrerpolicy' => $parsed['referrerpolicy'],
            'ratio' => sprintf('%.4F', $parsed['ratio']),
        ];
    }

    /**
     * The iframe address the page uses. A YouTube player answers its player API only when the address asks for
     * it (enablejsapi=1) and names the page's origin; other addresses are used as they are. A start position
     * (resuming) is YouTube's start parameter or Vimeo's #t= fragment, so the player opens there without
     * playing: no seek through the player API, which would start playback.
     *
     * @param string $src Checked https URL.
     * @param string $provider From playback::provider().
     * @param int $start Seconds to start at; 0 for none.
     * @return string
     */
    public static function player_src(string $src, string $provider, int $start = 0): string {
        global $CFG;
        if ($provider === playback::PROVIDER_VIMEO && $start > 0) {
            return preg_replace('/#.*$/', '', $src) . '#t=' . $start . 's';
        }
        if ($provider !== playback::PROVIDER_YOUTUBE) {
            return $src;
        }
        $site = parse_url($CFG->wwwroot);
        $origin = ($site['scheme'] ?? 'https') . '://' . ($site['host'] ?? '') . (isset($site['port']) ? ':' . $site['port'] : '');
        $url = new \moodle_url($src);
        $url->param('enablejsapi', 1);
        $url->param('origin', $origin);
        if ($start > 0) {
            $url->param('start', $start);
        }
        return $url->out(false);
    }
}
