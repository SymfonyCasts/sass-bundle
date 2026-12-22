<?php

/*
 * This file is part of the SymfonyCasts SassBundle package.
 * Copyright (c) SymfonyCasts <https://symfonycasts.com/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfonycasts\SassBundle\Tests\fixtures;

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;
use Symfonycasts\SassBundle\SymfonycastsSassBundle;

class SassTestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct()
    {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        return [
            new FrameworkBundle(),
            new SymfonycastsSassBundle(),
        ];
    }

    protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
    {
        $container->loadFromExtension('framework', [
            'secret' => 'foo',
            'test' => true,
            'http_method_override' => true,
            'handle_all_throwables' => true,
            'php_errors' => [
                'log' => true,
            ],
            'asset_mapper' => [
                'paths' => [
                    __DIR__.'/assets',
                ],
            ],
        ]);

        $container->loadFromExtension('symfonycasts_sass', [
            'root_sass' => [__DIR__.'/assets/indented_syntax.sass'],
            'binary' => null,
            'sass_options' => [
                'style' => 'compressed',
            ],
        ]);
    }

    public function getCacheDir(): string
    {
        return self::getTempDir().'/cache';
    }

    public function getLogDir(): string
    {
        return self::getTempDir().'/logs';
    }

    public static function getTempDir(): string
    {
        return sys_get_temp_dir().'/symfonycasts_sass_bundle';
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }
}
