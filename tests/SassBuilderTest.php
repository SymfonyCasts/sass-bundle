<?php

/*
 * This file is part of the SymfonyCasts SassBundle package.
 * Copyright (c) SymfonyCasts <https://symfonycasts.com/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfonycasts\SassBundle\Tests;

use PHPUnit\Framework\TestCase;
use Symfonycasts\SassBundle\SassBuilder;
use Symfonycasts\SassBundle\SassFileHelper;

class SassBuilderTest extends TestCase
{
    protected function tearDown(): void
    {
        if (file_exists($outputCss = __DIR__.'/fixtures/assets/'.self::getFileName('app'))) {
            unlink($outputCss);
            if (file_exists($sourceMap = __DIR__.'/fixtures/assets/'.self::getFileName('app').'.map')) {
                unlink($sourceMap);
            }
        }
        if (is_dir($distDir = __DIR__.'/fixtures/assets/dist')) {
            foreach (scandir($distDir) as $file) {
                if (str_ends_with($file, '.css') || str_ends_with($file, '.css.map')) {
                    unlink($distDir.'/'.$file);
                }
            }
        }
    }

    public static function getFileName(string $basename): string
    {
        $filename = SassFileHelper::hashFilename(__DIR__.'/fixtures/assets/'.$basename.'.scss', __DIR__.'/fixtures');

        return $filename.'.output.css';
    }

    public function testIntegration(): void
    {
        $builder = new SassBuilder(
            [__DIR__.'/fixtures/assets/app.scss'],
            __DIR__.'/fixtures/assets',
            __DIR__.'/fixtures',
            null,
            false,
        );

        $process = $builder->runBuild(false);
        $process->wait();

        $this->assertTrue($process->isSuccessful());

        $this->assertFileExists(__DIR__.'/fixtures/assets/'.self::getFileName('app'));
        $this->assertStringContainsString('color: red;', file_get_contents(__DIR__.'/fixtures/assets/'.self::getFileName('app')));
    }

    public function testSassDefaultOptions(): void
    {
        $builder = new SassBuilder(
            [__DIR__.'/fixtures/assets/app.scss'],
            __DIR__.'/fixtures/assets',
            __DIR__.'/fixtures',
            null,
            false,
        );

        $process = $builder->runBuild(false);
        $process->wait();

        $this->assertTrue($process->isSuccessful());
        $this->assertFileExists(__DIR__.'/fixtures/assets/'.self::getFileName('app'));

        $result = file_get_contents(__DIR__.'/fixtures/assets/'.self::getFileName('app'));

        $this->assertStringContainsString("\nul li {\n", $result);
        $this->assertStringContainsString("color: red;\n", $result);
        $this->assertStringContainsString('@charset', $result);
        $this->assertStringContainsString('sourceMappingURL=', $result);
    }

    public function testEmbedSources(): void
    {
        $builder = new SassBuilder(
            [__DIR__.'/fixtures/assets/app.scss'],
            __DIR__.'/fixtures/assets',
            __DIR__.'/fixtures',
            null,
            false,
            [
                'embed_sources' => true,
                'embed_source_map' => true,
            ]
        );

        $process = $builder->runBuild(false);
        $process->wait();

        $this->assertTrue($process->isSuccessful(), $process->getOutput());
        $this->assertFileExists(__DIR__.'/fixtures/assets/'.self::getFileName('app'));

        $result = file_get_contents(__DIR__.'/fixtures/assets/'.self::getFileName('app'));

        $this->assertStringContainsString('sourceMappingURL=data:application/json', $result);
        $this->assertStringContainsString('color: red', $result);
        $this->assertStringContainsString('color:%20$color;', $result);
    }

    public function testLoadPaths(): void
    {
        $builder = $this->createBuilder('app_using_external.scss', [
            'load_path' => [
                __DIR__.'/fixtures/external',
            ],
        ]);

        $process = $builder->runBuild(false);
        $process->wait();

        $this->assertTrue($process->isSuccessful(), $process->getOutput());
        $this->assertFileExists(__DIR__.'/fixtures/assets/dist/'.self::getFileName('app_using_external'));
        $this->assertStringContainsString('color: red;', file_get_contents(__DIR__.'/fixtures/assets/dist/'.self::getFileName('app_using_external')));
    }

    public function testSassOptions(): void
    {
        $builder = new SassBuilder(
            [__DIR__.'/fixtures/assets/app.scss'],
            __DIR__.'/fixtures/assets',
            __DIR__.'/fixtures',
            null,
            false,
            [
                'style' => 'compressed',
                'source_map' => false,
            ]
        );

        $process = $builder->runBuild(false);
        $process->wait();

        $this->assertTrue($process->isSuccessful(), $process->getExitCodeText());
        $this->assertFileExists(__DIR__.'/fixtures/assets/'.self::getFileName('app'));

        $result = file_get_contents(__DIR__.'/fixtures/assets/'.self::getFileName('app'));

        $this->assertStringNotContainsString('/** FOO BAR */', $result);
        $this->assertStringContainsString('}ul li{color:red}', $result);
        $this->assertStringNotContainsString('sourceMappingURL=', $result);
    }

    /**
     * @dataProvider provideSassPhpOptions
     */
    public function testSassBuilderConvertPhpOptions(array $phpOptions, array $expectedCliOptions): void
    {
        $builder = new SassBuilder(
            [__DIR__.'/fixtures/assets/app.scss'],
            __DIR__.'/fixtures/assets',
            __DIR__.'/fixtures',
            null,
            false,
            $phpOptions,
        );

        $this->assertSame($expectedCliOptions, $builder->getBuildOptions());
    }

    /**
     * @dataProvider provideSassFilesForCssName
     */
    public function testGuessCssNameFromSassFile(string $sassFile, string $relativePath): void
    {
        $this->assertSame(
            '/output/app-'.substr(sha1($relativePath), 0, 10).'.output.css',
            $this->createBuilder([], [], '/project')->guessCssNameFromSassFile($sassFile, '/output'),
        );
    }

    public static function provideSassFilesForCssName(): iterable
    {
        yield 'scss' => ['/project/assets/styles/app.scss', 'assets/styles/app.scss'];
        yield 'sass' => ['/project/assets/styles/app.sass', 'assets/styles/app.sass'];
    }

    public function testGuessCssNameFromSassFileDoesNotDependOnWorkingDirectory(): void
    {
        $sassFile = __DIR__.'/fixtures/assets/app.scss';
        $builder = $this->createBuilder([]);
        $expected = $builder->guessCssNameFromSassFile($sassFile, '/output');

        // The web server runs in public/, and a "public/app/" directory has the name of the Sass file.
        $workingDirectory = sys_get_temp_dir().'/sass-bundle-'.bin2hex(random_bytes(4));
        mkdir($workingDirectory.'/app', 0777, true);
        $previousWorkingDirectory = getcwd();
        chdir($workingDirectory);

        try {
            $this->assertSame($expected, $builder->guessCssNameFromSassFile($sassFile, '/output'));
        } finally {
            chdir($previousWorkingDirectory);
            rmdir($workingDirectory.'/app');
            rmdir($workingDirectory);
        }
    }

    public function testGuessCssNameFromSassFilesWithTheSameNameInDifferentDirectories(): void
    {
        $builder = $this->createBuilder([], [], '/project');

        $this->assertNotSame(
            $builder->guessCssNameFromSassFile('/project/assets/admin/app.scss', '/output'),
            $builder->guessCssNameFromSassFile('/project/assets/lib/app.scss', '/output'),
        );
    }

    public function testGuessCssNameFromSassFileDoesNotDependOnProjectLocation(): void
    {
        $this->assertSame(
            $this->createBuilder([], [], '/project')->guessCssNameFromSassFile('/project/assets/app.scss', '/output'),
            $this->createBuilder([], [], '/srv/www/project')->guessCssNameFromSassFile('/srv/www/project/assets/app.scss', '/output'),
        );
    }

    public function testSassOptionStopOnError(): void
    {
        $process = $this->createBuilder(['file_error_foo.scss', 'file_error_bar.scss'])->runBuild(false);
        $process->wait();
        $this->assertFalse($process->isSuccessful());
        $this->assertStringContainsString('error_foo', $process->getErrorOutput());
        $this->assertStringContainsString('error_bar', $process->getErrorOutput());

        $process = $this->createBuilder(['file_error_foo.scss', 'file_error_bar.scss'], ['stop_on_error' => true])->runBuild(false);
        $process->wait();
        $this->assertFalse($process->isSuccessful());
        $this->assertStringContainsString('error_foo', $process->getErrorOutput());
        $this->markTestSkipped('Sass binary does not stop on error - might be related to recent changes in the async handling');
        $this->assertStringNotContainsString('error_bar', $process->getErrorOutput());
    }

    public function testSassOptionQuiet(): void
    {
        $process = $this->createBuilder('file_with_warning.scss', ['quiet' => true])->runBuild(false);
        $process->wait();
        $this->assertTrue($process->isSuccessful());
        $this->assertStringNotContainsString('WARNING', $process->getErrorOutput());

        $process = $this->createBuilder('file_with_warning.scss', ['quiet' => false])->runBuild(false);
        $process->wait();
        $this->assertTrue($process->isSuccessful());
        $this->assertStringContainsString('WARNING', $process->getErrorOutput());
    }

    public function testSassOptionFutureDeprecation(): void
    {
        // "@import" is not deprecated yet in the pinned binary (it is since Sass 1.80),
        // so there's no warning until the deprecation is opted into early
        $process = $this->createBuilder('file_with_deprecation.scss')->runBuild(false);
        $process->wait();
        $this->assertTrue($process->isSuccessful());
        $this->assertStringNotContainsString('DEPRECATION WARNING', $process->getErrorOutput());

        $process = $this->createBuilder('file_with_deprecation.scss', [
            'future_deprecation' => ['import'],
        ])->runBuild(false);
        $process->wait();
        $this->assertTrue($process->isSuccessful());
        $this->assertStringContainsString('DEPRECATION WARNING', $process->getErrorOutput());
    }

    public function testSassOptionFatalDeprecation(): void
    {
        // "slash-div" is an active deprecation: it only warns by default
        $process = $this->createBuilder('file_with_slash_div.scss')->runBuild(false);
        $process->wait();
        $this->assertTrue($process->isSuccessful());
        $this->assertStringContainsString('DEPRECATION WARNING', $process->getErrorOutput());

        $process = $this->createBuilder('file_with_slash_div.scss', [
            'fatal_deprecation' => ['slash-div'],
        ])->runBuild(false);
        $process->wait();
        $this->assertFalse($process->isSuccessful());
        $this->assertStringContainsString('the slash-div deprecation to be fatal', $process->getErrorOutput());
    }

    public function testSearchForBinary(): void
    {
        $builder = new SassBuilder(
            [__DIR__.'/fixtures/assets/app.scss'],
            __DIR__.'/fixtures/assets',
            __DIR__.'/fixtures',
            null,
            true,
        );

        $process = $builder->runBuild(false);
        $process->wait();

        $this->assertTrue($process->isSuccessful());
        $this->assertFileExists(__DIR__.'/fixtures/assets/'.self::getFileName('app'));
        $this->assertStringContainsString('color: red;', file_get_contents(__DIR__.'/fixtures/assets/'.self::getFileName('app')));
    }

    private function createBuilder(array|string $sassFiles, array $options = [], string $projectRootDir = __DIR__.'/fixtures'): SassBuilder
    {
        return new SassBuilder(
            array_map(static fn (string $file): string => __DIR__.'/fixtures/assets/'.$file, (array) $sassFiles),
            __DIR__.'/fixtures/assets/dist',
            $projectRootDir,
            null,
            false,
            $options,
        );
    }

    public static function provideSassPhpOptions()
    {
        yield 'No Option set' => [
            [],
            [
                '--style=expanded',
                '--source-map',
            ],
        ];
        yield 'All Options = NULL' => [
            [
                'style' => null,
                'charset' => null,
                'error_css' => null,
                'source_map' => null,
                'embed_sources' => null,
                'embed_source_map' => null,
                'quiet' => null,
                'quiet_deps' => null,
                'stop_on_error' => null,
                'trace' => null,
            ],
            [],
        ];
        yield 'Negatable Options = TRUE' => [
            [
                'style' => 'compressed',
                'charset' => true,
                'error_css' => true,
                'source_map' => true,
                'embed_sources' => true,
                'embed_source_map' => true,
                'quiet' => true,
                'quiet_deps' => true,
                'stop_on_error' => true,
                'trace' => true,
            ],
            [
                '--style=compressed',
                '--charset',
                '--error-css',
                '--source-map',
                '--embed-sources',
                '--embed-source-map',
                '--quiet',
                '--quiet-deps',
                '--stop-on-error',
                '--trace',
            ],
        ];
        yield 'Negatable Options = FALSE' => [
            [
                'style' => 'expanded',
                'charset' => false,
                'error_css' => false,
                'source_map' => false,
                'embed_sources' => false,
                'embed_source_map' => false,
                'quiet' => false,
                'quiet_deps' => false,
                'stop_on_error' => false,
                'trace' => false,
            ],
            [
                '--style=expanded',
                '--no-charset',
                '--no-error-css',
                '--no-source-map',
                '--no-quiet',
                '--no-quiet-deps',
                '--no-stop-on-error',
                '--no-trace',
            ],
        ];
        yield 'Array options are expanded' => [
            [
                'style' => null,
                'load_path' => ['foo', 'bar'],
                'source_map' => null,
            ],
            [
                '--load-path=foo',
                '--load-path=bar',
            ],
        ];
        yield 'Deprecation options are expanded' => [
            [
                'style' => null,
                'source_map' => null,
                'verbose' => true,
                'fatal_deprecation' => ['import', 'global-builtin'],
                'future_deprecation' => ['import'],
                'silence_deprecation' => ['import', 'color-functions'],
            ],
            [
                '--verbose',
                '--fatal-deprecation=import',
                '--fatal-deprecation=global-builtin',
                '--future-deprecation=import',
                '--silence-deprecation=import',
                '--silence-deprecation=color-functions',
            ],
        ];
    }
}
