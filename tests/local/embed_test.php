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
 * Tests for the embed code parser.
 *
 * @package    mod_trackedvideo
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(embed::class)]
final class embed_test extends \advanced_testcase {
    /** @var string[] Hosts used by the tests. */
    private const HOSTS = ['www.youtube-nocookie.com', 'player.vimeo.com', '*.panopto.com'];

    public function test_youtube_iframe_is_kept(): void {
        $code = '<iframe width="560" height="315" src="https://www.youtube-nocookie.com/embed/abc?si=x&amp;start=5" '
            . 'title="Week 3" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; '
            . 'gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" '
            . 'allowfullscreen></iframe>';
        $result = embed::parse($code, self::HOSTS);
        $this->assertNull($result['error']);
        $this->assertSame('https://www.youtube-nocookie.com/embed/abc?si=x&start=5', $result['src']);
        $this->assertSame('Week 3', $result['title']);
        $this->assertSame('strict-origin-when-cross-origin', $result['referrerpolicy']);
        $this->assertStringContainsString('fullscreen', $result['allow']);
        $this->assertStringContainsString('picture-in-picture', $result['allow']);
        $this->assertEqualsWithDelta(56.25, $result['ratio'], 0.001);
        $this->assertSame(0, $result['discarded']);
    }

    public function test_vimeo_wrapper_and_script_are_discarded(): void {
        $code = '<div style="padding:56.25% 0 0 0;position:relative;"><iframe '
            . 'src="https://player.vimeo.com/video/123?h=abc" frameborder="0" allow="autoplay; fullscreen; picture-in-picture" '
            . 'style="position:absolute;top:0;left:0;width:100%;height:100%;" title="Talk" onload="alert(1)"></iframe></div>'
            . '<script src="https://player.vimeo.com/api/player.js"></script>';
        $result = embed::parse($code, self::HOSTS);
        $this->assertNull($result['error']);
        $this->assertSame('https://player.vimeo.com/video/123?h=abc', $result['src']);
        $this->assertSame(2, $result['discarded']);

        $this->resetAfterTest();
        set_config('allowedhosts', 'player.vimeo.com', 'mod_trackedvideo');
        $context = embed::export_for_template($code, 'Fallback');
        $this->assertTrue($context['hasplayer']);
        $this->assertSame('Talk', $context['title']);
        $this->assertSame('autoplay; fullscreen; picture-in-picture', $context['allow']);
    }

    public function test_referrer_policy_that_leaks_more_is_dropped(): void {
        $code = '<iframe src="https://player.vimeo.com:443/v" referrerpolicy="unsafe-url"></iframe>';
        $result = embed::parse($code, self::HOSTS);
        $this->assertNull($result['error']);
        $this->assertNull($result['referrerpolicy']);
    }

    public function test_bare_url_and_wildcard_host(): void {
        $result = embed::parse('https://uni.hosted.panopto.com/Panopto/Pages/Embed.aspx?id=1', self::HOSTS);
        $this->assertNull($result['error']);
        $this->assertSame(embed::DEFAULT_RATIO, $result['ratio']);
        // The wildcard does not allow the bare domain.
        $this->assertSame('embederror_host', embed::parse('https://panopto.com/x', self::HOSTS)['error']);
    }

    /**
     * Links to video pages, and the player address each becomes.
     *
     * @return array
     */
    public static function link_provider(): array {
        $vimeo = 'https://player.vimeo.com/video/123456789';
        $nocookie = 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ';
        return [
            'vimeo' => ['https://vimeo.com/123456789', $vimeo],
            'vimeo without scheme' => ['vimeo.com/123456789', $vimeo],
            'vimeo www and slash' => ['https://www.vimeo.com/123456789/', $vimeo],
            'vimeo unlisted' => ['https://vimeo.com/123456789/AbCdEf1234', $vimeo . '?h=abcdef1234'],
            'vimeo unlisted as h' => ['https://vimeo.com/123456789?h=abcdef1234&share=copy', $vimeo . '?h=abcdef1234'],
            'vimeo channel' => ['https://vimeo.com/channels/staffpicks/123456789', $vimeo],
            'vimeo showcase' => ['https://vimeo.com/showcase/9876/video/123456789', $vimeo],
            'vimeo group' => ['https://vimeo.com/groups/name/videos/123456789', $vimeo],
            'vimeo manage' => ['https://vimeo.com/manage/videos/123456789/abcdef1234', $vimeo . '?h=abcdef1234'],
            'youtube watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=10s', $nocookie],
            'youtube short link' => ['https://youtu.be/dQw4w9WgXcQ?si=x', $nocookie],
            'youtube mobile' => ['https://m.youtube.com/watch?v=dQw4w9WgXcQ', $nocookie],
            'youtube shorts' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', $nocookie],
        ];
    }

    /**
     * A link to a Vimeo or YouTube video page becomes the player's address, and the page reads playback from it.
     *
     * @param string $link Pasted link.
     * @param string $src Expected player address.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('link_provider')]
    public function test_video_page_link_becomes_the_player(string $link, string $src): void {
        $hosts = ['player.vimeo.com', 'www.youtube-nocookie.com', 'www.youtube.com'];
        $result = embed::parse($link, $hosts);
        $this->assertNull($result['error']);
        $this->assertSame($src, $result['src']);
        $this->assertNotSame('', $result['provider']);
    }

    public function test_links_that_are_not_video_pages(): void {
        $hosts = ['player.vimeo.com', 'www.youtube.com'];
        // Only www.youtube.com is allowed: the link uses it.
        $this->assertSame('https://www.youtube.com/embed/dQw4w9WgXcQ', embed::player_link('youtu.be/dQw4w9WgXcQ', $hosts));
        // Pages that are not one video.
        $this->assertNull(embed::player_link('https://vimeo.com/channels/staffpicks', $hosts));
        $this->assertNull(embed::player_link('https://www.youtube.com/@channel', $hosts));
        $this->assertNull(embed::player_link('https://vimeo.com.evil.example/123456789', $hosts));
        // A vimeo.com page that is not a video is refused as a host that is not allowed, not shown.
        $this->assertSame('embederror_host', embed::parse('https://vimeo.com/about', $hosts)['error']);
        // A player address is kept as it is, privacy code included.
        $player = 'https://player.vimeo.com/video/123456789?h=abcdef1234';
        $this->assertSame($player, embed::parse($player, $hosts)['src']);
    }

    public function test_player_size(): void {
        $this->resetAfterTest();
        $this->assertSame(embed::SIZE_LARGE, embed::clean_size(null));
        $this->assertSame(embed::SIZE_LARGE, embed::clean_size('enormous'));
        $this->assertSame(embed::SIZE_SMALL, embed::clean_size('small'));
        $this->assertSame(embed::SIZE_LARGE, embed::default_size());
        set_config('playersize', embed::SIZE_FULL, 'mod_trackedvideo');
        $this->assertSame(embed::SIZE_FULL, embed::default_size());
        $this->assertCount(4, embed::size_options());
        $context = embed::export_for_template('https://vimeo.com/123456789', 'Week 4', 0, embed::SIZE_MEDIUM);
        $this->assertSame(embed::SIZE_MEDIUM, $context['size']);
    }

    /**
     * Codes that must be refused, with the reason.
     *
     * @return array
     */
    public static function refused_provider(): array {
        return [
            'empty' => ['   ', 'embederror_empty'],
            'script only' => ['<script>alert(1)</script>', 'embederror_noiframe'],
            'two iframes' => [
                '<iframe src="https://player.vimeo.com/a"></iframe><iframe src="https://player.vimeo.com/b"></iframe>',
                'embederror_manyiframes',
            ],
            'http' => ['<iframe src="http://player.vimeo.com/video/1"></iframe>', 'embederror_nothttps'],
            'javascript' => ['<iframe src="javascript:alert(1)"></iframe>', 'embederror_nothttps'],
            'data' => ['<iframe src="data:text/html,hi"></iframe>', 'embederror_nothttps'],
            'srcdoc only' => ['<iframe srcdoc="<script>alert(1)</script>"></iframe>', 'embederror_nothttps'],
            'credentials' => ['<iframe src="https://user:pw@player.vimeo.com/video/1"></iframe>', 'embederror_nothttps'],
            'host not allowed' => ['<iframe src="https://evil.example/video"></iframe>', 'embederror_host'],
            'other port' => ['<iframe src="https://player.vimeo.com:8443/video/1"></iframe>', 'embederror_nothttps'],
            'lookalike host' => ['<iframe src="https://player.vimeo.com.evil.example/v"></iframe>', 'embederror_host'],
            'too long' => [str_repeat('a', embed::MAX_LENGTH + 1), 'embederror_toolong'],
        ];
    }

    /**
     * Refused codes give the expected error.
     *
     * @param string $code Embed code.
     * @param string $error Expected string key.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refused_provider')]
    public function test_refused(string $code, string $error): void {
        $this->assertSame($error, embed::parse($code, self::HOSTS)['error']);
    }

    public function test_no_hosts_configured(): void {
        $this->resetAfterTest();
        set_config('allowedhosts', '', 'mod_trackedvideo');
        $this->assertSame('embederror_nohosts', embed::parse('<iframe src="https://player.vimeo.com/v"></iframe>')['error']);
    }

    public function test_allowed_hosts_setting_is_cleaned(): void {
        $this->resetAfterTest();
        set_config('allowedhosts', "https://Player.Vimeo.com/video\n*.panopto.com\n\nnot a host!\n", 'mod_trackedvideo');
        $this->assertSame(['player.vimeo.com', '*.panopto.com'], embed::allowed_hosts());
    }

    public function test_rendered_template_escapes_and_drops_attributes(): void {
        global $PAGE;
        $this->resetAfterTest();
        set_config('allowedhosts', 'player.vimeo.com', 'mod_trackedvideo');
        $code = '<iframe src="https://player.vimeo.com/video/1?a=1&amp;b=2" title="&lt;b&gt;T&lt;/b&gt; &quot;x&quot;" '
            . 'onload="alert(1)" style="x" srcdoc="<p>x</p>" allow="camera; autoplay"></iframe>';
        $html = $PAGE->get_renderer('core')->render_from_template(
            'mod_trackedvideo/player',
            embed::export_for_template($code, 'Fallback')
        );
        $this->assertStringContainsString('data-provider="vimeo" src="https://player.vimeo.com/video/1?a=1&amp;b=2"', $html);
        $this->assertStringContainsString('title="T &quot;x&quot;"', $html);
        // A quote in the address is refused rather than escaped.
        $quoted = embed::parse('<iframe src="https://player.vimeo.com/v?a=&quot;x"></iframe>');
        $this->assertSame('embederror_nothttps', $quoted['error']);
        $this->assertStringNotContainsString('onload', $html);
        $this->assertStringNotContainsString('srcdoc', $html);
        $this->assertStringNotContainsString('camera', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('allowfullscreen', $html);
    }
}
