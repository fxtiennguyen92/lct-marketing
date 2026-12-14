<?php

namespace Tests\Feature\SeoCheck;

use App\Modules\SeoCheck\Support\RobotsTxt;
use PHPUnit\Framework\TestCase;

class RobotsTxtTest extends TestCase
{
    public function test_empty_file_allows_everything(): void
    {
        $robots = new RobotsTxt('');
        $this->assertTrue($robots->isAllowed('OAI-SearchBot'));
    }

    public function test_specific_group_overrides_star(): void
    {
        $robots = new RobotsTxt("User-agent: *\nDisallow: /\n\nUser-agent: Googlebot\nAllow: /\n");
        $this->assertTrue($robots->isAllowed('Googlebot'));
        $this->assertTrue($robots->isAllowed('googlebot'));
        $this->assertFalse($robots->isAllowed('OAI-SearchBot'));
        $this->assertTrue($robots->hasGroupFor('Googlebot'));
        $this->assertFalse($robots->hasGroupFor('Bingbot'));
    }

    public function test_grouped_user_agents_share_rules(): void
    {
        $robots = new RobotsTxt("User-agent: GPTBot\nUser-agent: ClaudeBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n");
        $this->assertFalse($robots->isAllowed('GPTBot'));
        $this->assertFalse($robots->isAllowed('ClaudeBot'));
        $this->assertTrue($robots->isAllowed('Claude-SearchBot'));
    }

    public function test_empty_disallow_means_allow(): void
    {
        $robots = new RobotsTxt("User-agent: *\nDisallow:\n");
        $this->assertTrue($robots->isAllowed('PerplexityBot'));
    }

    public function test_longest_match_and_allow_wins_ties(): void
    {
        $robots = new RobotsTxt("User-agent: *\nDisallow: /\nAllow: /$\nDisallow: /private\nAllow: /private/public\n");
        $this->assertTrue($robots->isAllowed('x', '/'));
        $this->assertFalse($robots->isAllowed('x', '/about'));
        $this->assertFalse($robots->isAllowed('x', '/private/a'));
        $this->assertTrue($robots->isAllowed('x', '/private/public/a'));

        $tie = new RobotsTxt("User-agent: *\nDisallow: /a\nAllow: /a\n");
        $this->assertTrue($tie->isAllowed('x', '/a'));
    }

    public function test_wildcards_comments_and_sitemaps(): void
    {
        $robots = new RobotsTxt("# comment\nUser-agent: * # all\nDisallow: /*.pdf$\nSitemap: https://a.vn/sitemap.xml\nsitemap: https://a.vn/news.xml\n");
        $this->assertFalse($robots->isAllowed('x', '/files/a.pdf'));
        $this->assertTrue($robots->isAllowed('x', '/files/a.pdf?x=1'));
        $this->assertTrue($robots->isAllowed('x', '/'));
        $this->assertSame(['https://a.vn/sitemap.xml', 'https://a.vn/news.xml'], $robots->sitemaps());
    }

    public function test_rules_after_new_user_agent_start_new_group(): void
    {
        $robots = new RobotsTxt("User-agent: Bingbot\nDisallow: /\nUser-agent: OAI-SearchBot\nAllow: /\n");
        $this->assertFalse($robots->isAllowed('Bingbot'));
        $this->assertTrue($robots->isAllowed('OAI-SearchBot'));
    }
}
