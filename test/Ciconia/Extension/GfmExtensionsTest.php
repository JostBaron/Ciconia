<?php

use Ciconia\Ciconia;
use Ciconia\Extension\Gfm\FencedCodeBlockExtension;
use Ciconia\Extension\Gfm\InlineStyleExtension;
use Ciconia\Extension\Gfm\TableExtension;
use Ciconia\Extension\Gfm\TaskListExtension;
use Ciconia\Extension\Gfm\UrlAutoLinkExtension;
use Ciconia\Extension\Gfm\WhiteSpaceExtension;
use Symfony\Component\Finder\Finder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests Ciconia\Extensions\Gfm\*
 *
 * @author Kazuyuki Hayashi <hayashi@siance.co.jp>
 */
#[Group('Markdown')]
#[Group('MarkdownGfm')]
class GfmExtensionsTest extends \PHPUnit\Framework\TestCase
{

    /**
     * Test all gfm patterns
     *
     * See `test/Resources/gfm`
     *
     * @param string $name     Name of the test case
     * @param string $markdown The Markdown content
     * @param string $expected Expected output
     */
    #[DataProvider('gfmProvider')]
    public function testGfmPatterns($name, $markdown, $expected)
    {
        $ciconia = new Ciconia();
        $ciconia->addExtensions([
            new FencedCodeBlockExtension(),
            new InlineStyleExtension(),
            new WhiteSpaceExtension(),
            new TaskListExtension(),
            new TableExtension(),
            new UrlAutoLinkExtension()
        ]);

        $expected = str_replace("\r\n", "\n", $expected);
        $expected = str_replace("\r", "\n", $expected);
        $html     = $ciconia->render($markdown);

        $this->assertEquals($expected, $html, sprintf('%s failed', $name));
    }

    /**
     * On strict mode
     *
     * @param string $name     Name of the test case
     * @param string $markdown The Markdown content
     * @param string $expected Expected output
     */
    #[DataProvider('strictModeProvider')]
    public function testStrictMode($name, $markdown, $expected)
    {
        $this->expectException(\Ciconia\Exception\SyntaxError::class);
        $ciconia = new Ciconia();
        $ciconia->addExtensions([
            new FencedCodeBlockExtension(),
            new InlineStyleExtension(),
            new WhiteSpaceExtension(),
            new TaskListExtension(),
            new TableExtension(),
            new UrlAutoLinkExtension()
        ]);

        $html = $ciconia->render($markdown, ['strict' => true]);

        $this->assertEquals($expected, $html, sprintf('%s failed', $name));
    }

    /**
     * @param $name
     * @param $markdown
     * @param $expected
     */
    #[DataProvider('pygmentsModeProvider')]
    public function testPygmentsMode($name, $markdown, $expected)
    {
        // kzykhys/pygments relies on symfony/process' ProcessBuilder, which was removed in symfony/process 4.0.
        if (!class_exists('KzykHys\\Pygments\\Pygments') || !class_exists('Symfony\\Component\\Process\\ProcessBuilder')) {
            $this->markTestSkipped('kzykhys/pygments is not installed or not usable with the installed symfony/process.');
        }

        $ciconia = new Ciconia();
        $ciconia->addExtensions([
            new FencedCodeBlockExtension()
        ]);

        $html = $ciconia->render($markdown, ['pygments' => true]);

        $this->assertEquals($expected, $html, sprintf('%s failed', $name));
    }

    /**
     * @return array
     */
    public static function gfmProvider()
    {
        $finder = Finder::create()
            ->in(__DIR__.'/../Resources/gfm')
            ->files()
            ->name('*.md');

        return self::processPatterns($finder);
    }

    /**
     * @return array
     */
    public static function strictModeProvider()
    {
        $finder = Finder::create()
            ->in(__DIR__.'/../Resources/options/strict/gfm')
            ->files()
            ->name('*.md');

        return self::processPatterns($finder);
    }

    /**
     * @return array
     */
    public static function pygmentsModeProvider()
    {
        $finder = Finder::create()
            ->in(__DIR__.'/../Resources/options/pygments')
            ->files()
            ->name('*.md');

        return self::processPatterns($finder);
    }

    /**
     * @param Finder|\Symfony\Component\Finder\SplFileInfo[] $finder
     *
     * @return array
     */
    protected static function processPatterns(Finder $finder)
    {
        $patterns = [];

        foreach ($finder as $file) {
            $name       = preg_replace('/\.(md|out)$/', '', $file->getFilename());
            $expected   = trim(file_get_contents(preg_replace('/\.md$/', '.out', $file->getPathname())));
            $expected   = str_replace("\r\n", "\n", $expected);
            $expected   = str_replace("\r", "\n", $expected);
            $patterns[] = [$name, $file->getContents(), $expected];
        }

        return $patterns;
    }

} 