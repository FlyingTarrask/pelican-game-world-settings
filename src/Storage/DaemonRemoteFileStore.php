<?php

declare(strict_types=1);

namespace FlyingTarrask\GameWorldSettings\Storage;

use FlyingTarrask\GameWorldSettings\Exception\FileMissingException;
use Throwable;

/**
 * Wings file API via Pelican's DaemonFileRepository.
 * Paths stay relative in the domain layer; this adapter sends a leading slash, which the panel file manager uses.
 */
final class DaemonRemoteFileStore implements RemoteFileStore
{
    public function __construct(private readonly object $repository)
    {
    }

    public function getContent(string $path): string
    {
        try {
            return (string) $this->repository->getContent($this->filePath($path), 2_000_000);
        } catch (Throwable $exception) {
            if ($this->isNotFound($exception)) {
                throw new FileMissingException('File not found: '.$path, 0, $exception);
            }

            throw $exception;
        }
    }

    public function putContent(string $path, string $content): void
    {
        $this->repository->putContent($this->filePath($path), $content);
    }

    public function listDirectory(string $path): array
    {
        try {
            $json = $this->repository->getDirectory($this->filePath($path));
        } catch (Throwable $exception) {
            if ($this->isNotFound($exception)) {
                return [];
            }

            throw $exception;
        }

        return $this->normalizeListing($json);
    }

    public function createDirectory(string $name, string $parent): void
    {
        $parentPath = $parent === '' || $parent === '/' ? '/' : $this->filePath($parent);

        try {
            $this->repository->createDirectory($name, $parentPath);
        } catch (Throwable $exception) {
            if ($this->isExists($exception)) {
                return;
            }

            throw $exception;
        }
    }

    public function deleteFiles(string $root, array $names): void
    {
        if ($names === []) {
            return;
        }

        $this->repository->deleteFiles($this->filePath($root), $names);
    }

    public function exists(string $path): bool
    {
        try {
            $this->repository->getContent($this->filePath($path), 32);

            return true;
        } catch (Throwable $exception) {
            if ($this->isNotFound($exception)) {
                return false;
            }

            if ($this->isTooLarge($exception)) {
                return true;
            }

            throw $exception;
        }
    }

    private function filePath(string $path): string
    {
        return '/'.ltrim($path, '/');
    }

    /** @return list<array{name:string,is_file:bool}> */
    private function normalizeListing(mixed $json): array
    {
        $rows = $json;

        if (is_array($json) && isset($json['data']) && is_array($json['data'])) {
            $rows = $json['data'];
        } elseif (is_array($json) && isset($json['files']) && is_array($json['files'])) {
            $rows = $json['files'];
        }

        if (!is_array($rows)) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $name = (string) ($row['name'] ?? '');
            if ($name === '' || $name === '.' || $name === '..' || str_contains($name, '/') || str_contains($name, '\\')) {
                continue;
            }

            $isFile = $row['is_file'] ?? $row['file'] ?? true;
            if (is_string($isFile)) {
                $isFile = $isFile === 'file';
            }

            $out[] = ['name' => $name, 'is_file' => (bool) $isFile];
        }

        return $out;
    }

    private function isNotFound(Throwable $exception): bool
    {
        $class = $exception::class;

        return str_contains($class, 'FileNotFoundException') || $exception->getCode() === 404;
    }

    private function isExists(Throwable $exception): bool
    {
        return str_contains($exception::class, 'FileExistsException');
    }

    private function isTooLarge(Throwable $exception): bool
    {
        return str_contains($exception::class, 'FileSizeTooLargeException');
    }
}
