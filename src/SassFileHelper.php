<?php

/*
 * This file is part of the SymfonyCasts SassBundle package.
 * Copyright (c) SymfonyCasts <https://symfonycasts.com/>
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfonycasts\SassBundle;

use Symfony\Component\Filesystem\Exception\InvalidArgumentException;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Finder\Finder;

/**
 * @internal
 */
final class SassFileHelper
{
    /**
     * The extensions Dart Sass compiles, both of which this bundle accepts.
     */
    private const SASS_EXTENSIONS = ['.scss', '.sass'];

    public static function isSassFile(string $path): bool
    {
        foreach (self::SASS_EXTENSIONS as $extension) {
            if (str_ends_with($path, $extension)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Removes the Sass extension from a path, leaving anything else untouched.
     */
    public static function stripSassExtension(string $path): string
    {
        foreach (self::SASS_EXTENSIONS as $extension) {
            if (str_ends_with($path, $extension)) {
                return substr($path, 0, -\strlen($extension));
            }
        }

        return $path;
    }

    /**
     * Expands a configured sass path into concrete input files.
     *
     * Supports:
     *  - an existing file
     *  - an existing directory (equivalent to <dir>/ ** / *)
     *  - glob patterns including ** (matched against relative path under the base dir)
     *
     * Ignores files whose *basename* starts with "_" (Sass partials).
     *
     * @return array<string> absolute file paths
     */
    public function resolveSassInput(string $sassPath, ?string $baseDir = null): array
    {
        if (null !== $baseDir && !Path::isAbsolute($sassPath)) {
            $sassPath = Path::makeAbsolute($sassPath, $baseDir);
        }

        // 1) Directory: treat as "<dir>/**/*" (any extension)
        if (is_dir($sassPath)) {
            $finder = new Finder();
            $finder
                ->files()
                ->in($sassPath) // recursive by default
                ->ignoreDotFiles(true)
                ->ignoreVCS(true)
                ->notName('_*')
                ->sortByName()
            ;

            $files = [];
            foreach ($finder as $file) {
                $files[] = $file->getRealPath() ?: $file->getPathname();
            }

            return $files;
        }

        // 2) Exact file
        if (is_file($sassPath)) {
            return str_starts_with(basename($sassPath), '_') ? [] : [$sassPath];
        }

        // 3) Glob/pattern (supports **)
        if (!$this->looksLikeGlob($sassPath)) {
            // Not a glob, so just return the path as-is
            return [$sassPath];
        }

        [$baseDirFromGlob, $relativeGlob] = $this->splitGlobBaseDir($sassPath);

        if (!is_dir($baseDirFromGlob)) {
            throw new \Exception(\sprintf('Could not find Sass directory: "%s" (from "%s")', $baseDirFromGlob, $sassPath));
        }

        $regex = $this->globToRegex($relativeGlob);

        $finder = new Finder();
        $finder
            ->files()
            ->in($baseDirFromGlob) // recursive
            ->ignoreDotFiles(true)
            ->ignoreVCS(true)
            ->notName('_*')
            ->sortByName()
        ;

        $files = [];
        foreach ($finder as $file) {
            $rel = self::normalizePath($file->getRelativePathname());

            if (!preg_match($regex, $rel)) {
                continue;
            }

            $files[] = self::normalizePath($file->getRealPath() ?: $file->getPathname());
        }

        return $files;
    }

    /**
     * Hashes the path relative to the project root, so the name is the same wherever the project is located.
     */
    public static function hashFilename(string $sassFile, string $projectRootDir): string
    {
        $path = realpath($sassFile);
        $rootDir = realpath($projectRootDir);
        if (false === $path || false === $rootDir) {
            // Resolve both paths or none: a symlink resolved on one side only gives a wrong relative path.
            $path = $sassFile;
            $rootDir = $projectRootDir;
        }

        try {
            // The result always uses "/", so the hash is the same on every OS.
            $relativePath = Path::makeRelative($path, $rootDir);
        } catch (InvalidArgumentException) {
            // There is no relative path between two Windows drives.
            $relativePath = self::normalizePath($path);
        }

        $hash = substr(sha1($relativePath), 0, 10);

        return basename(self::stripSassExtension($sassFile)).'-'.$hash;
    }

    public static function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }

    private function looksLikeGlob(string $path): bool
    {
        return false !== strpbrk($path, '*?[');
    }

    /**
     * Splits an absolute glob path into:
     *  - base directory (no glob tokens)
     *  - remaining glob relative to that base directory
     *
     * @return array{0:string,1:string}
     */
    private function splitGlobBaseDir(string $absoluteGlobPath): array
    {
        $p = self::normalizePath($absoluteGlobPath);

        $positions = array_filter([
            strpos($p, '*'),
            strpos($p, '?'),
            strpos($p, '['),
        ], static fn ($v) => false !== $v);

        $firstGlobPos = min($positions);

        $slashPos = strrpos(substr($p, 0, $firstGlobPos), '/');
        if (false === $slashPos) {
            return ['.', $p];
        }

        $baseDir = substr($p, 0, $slashPos);
        $relativeGlob = ltrim(substr($p, $slashPos + 1), '/');

        return [$baseDir, $relativeGlob];
    }

    /**
     * Converts a glob (using "/" separators) into a regex that matches the *entire* relative pathname.
     *
     * Tokens:
     *  - ** => ".*" (any number of path segments)
     *  - *  => "[^/]*"
     *  - ?  => "[^/]"
     *  - [..] character class is passed through best-effort
     */
    private function globToRegex(string $glob): string
    {
        $g = self::normalizePath($glob);

        $re = '';
        $len = \strlen($g);

        for ($i = 0; $i < $len; ++$i) {
            $ch = $g[$i];

            if ('*' === $ch && ($i + 1 < $len) && '*' === $g[$i + 1]) {
                ++$i;
                $re .= '.*';
                continue;
            }

            if ('*' === $ch) {
                $re .= '[^/]*';
                continue;
            }

            if ('?' === $ch) {
                $re .= '[^/]';
                continue;
            }

            if ('[' === $ch) {
                $end = strpos($g, ']', $i + 1);
                if (false === $end) {
                    $re .= '\[';
                } else {
                    $re .= substr($g, $i, $end - $i + 1);
                    $i = $end;
                }
                continue;
            }

            if ('~' === $ch) {
                $re .= '\~';
                continue;
            }

            if (preg_match('/[.()+^$|{}\\\\]/', $ch)) {
                $re .= '\\'.$ch;
            } else {
                $re .= $ch;
            }
        }

        return '~^'.$re.'$~u';
    }
}
