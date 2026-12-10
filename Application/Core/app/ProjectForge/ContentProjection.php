<?php

namespace App\ProjectForge;

use Symfony\Component\HttpKernel\Exception\HttpException;

class ContentProjection
{
    public static function path(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 4096 && mb_check_encoding($value, 'UTF-8') && ! str_starts_with($value, '/')
            && ! preg_match('/\A[A-Za-z]:/', $value) && ! str_contains($value, '\\') && ! str_contains($value, "\0")
            && ($value === '' || ! array_intersect(explode('/', $value), ['', '.', '..']));
    }

    private function require(bool $valid): void
    {
        if (! $valid) {
            throw new HttpException(503, 'ProjectForge returned an unavailable result.');
        }
    }

    private function fields(mixed $value, array $keys): bool
    {
        return is_array($value) && count($value) === count($keys) && array_diff(array_keys($value), $keys) === [];
    }

    public function validate(mixed $value, string $repository, array $parameters): array
    {
        $this->require($this->fields($value, ['data', 'position']) && is_array($value['data']) && ($value['position'] === null || is_array($value['position'])));
        $data = $value['data'];
        $files = $parameters['operation'] === 'files';
        $this->require($this->fields($data, $files ? ['repositoryId', 'revision', 'path', 'kind', 'entries'] : ['repositoryId', 'revision', 'commits'])
            && $data['repositoryId'] === $repository && $data['revision'] === $parameters['revision']);
        $oid = fn ($id) => is_string($id) && preg_match('/\A[a-f0-9]{'.strlen($parameters['revision']).'}\z/', $id) === 1;
        $entries = $data[$files ? 'entries' : 'commits'];
        $this->require(is_array($entries) && array_is_list($entries) && count($entries) <= $parameters['limit'] && ($value['position'] === null || $entries !== []));
        if ($files) {
            $this->require($data['path'] === $parameters['path'] && in_array($data['kind'], ['file', 'directory'], true));
            $directory = $data['kind'] === 'directory';
            $this->require($directory || (count($entries) === 1 && $value['position'] === null));
            $previous = null;
            foreach ($entries as $entry) {
                $this->require($this->fields($entry, ['path', 'name', 'kind', 'objectId', 'sizeBytes', 'text', 'contentState']));
                $this->require(self::path($entry['path']) && is_string($entry['name']) && $entry['name'] !== '' && ! str_contains($entry['name'], '/')
                    && $entry['name'] === basename($entry['path']) && $oid($entry['objectId']) && in_array($entry['kind'], ['file', 'directory', 'symlink', 'submodule'], true));
                $this->require(in_array($entry['kind'], ['file', 'symlink'], true) ? is_int($entry['sizeBytes']) && $entry['sizeBytes'] >= 0 && $entry['sizeBytes'] <= 9007199254740991 : $entry['sizeBytes'] === null);
                if ($directory) {
                    $this->require($entry['path'] === ($data['path'] === '' ? '' : $data['path'].'/').$entry['name'] && $entry['text'] === null && $entry['contentState'] === 'metadata_only'
                        && ($previous === null || strcmp($previous, $entry['path']) < 0));
                } else {
                    $this->require($entry['path'] === $data['path'] && $entry['kind'] !== 'directory');
                    if ($entry['kind'] !== 'file') {
                        $this->require($entry['text'] === null && $entry['contentState'] === 'metadata_only');
                    } elseif ($entry['contentState'] === 'inline') {
                        $this->require(is_string($entry['text']) && strlen($entry['text']) <= 1048576 && strlen($entry['text']) === $entry['sizeBytes']
                            && mb_check_encoding($entry['text'], 'UTF-8') && ! str_contains($entry['text'], "\0"));
                    } else {
                        $this->require($entry['text'] === null && (($entry['contentState'] === 'too_large' && $entry['sizeBytes'] > 1048576)
                            || ($entry['contentState'] === 'binary' && $entry['sizeBytes'] <= 1048576)));
                    }
                }
                $previous = $entry['path'];
            }
            if ($value['position'] !== null) {
                $this->require($directory && $this->fields($value['position'], ['after']) && $value['position']['after'] === $previous);
            }
        } else {
            $seen = [];
            foreach ($entries as $commit) {
                $this->require($this->fields($commit, ['id', 'parentIds', 'subject', 'authoredAt']) && $oid($commit['id']) && ! isset($seen[$commit['id']])
                    && is_array($commit['parentIds']) && array_is_list($commit['parentIds']) && is_string($commit['subject']) && mb_check_encoding($commit['subject'], 'UTF-8'));
                $parents = $commit['parentIds'];
                foreach ($parents as $parent) {
                    $this->require($oid($parent));
                }
                sort($parents, SORT_STRING);
                $this->require($parents === $commit['parentIds']);
                if ($commit['authoredAt'] !== null) {
                    $date = $commit['authoredAt'];
                    $this->require(is_string($date) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/', $date) === 1);
                    $instant = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $date, new \DateTimeZone('UTC'));
                    $this->require($instant && $instant->format('Y-m-d\TH:i:s\Z') === $date);
                }
                $seen[$commit['id']] = true;
            }
            if ($value['position'] !== null) {
                $this->require($this->fields($value['position'], ['frontier', 'seen']));
                foreach (['frontier', 'seen'] as $field) {
                    $this->require(is_array($value['position'][$field]) && array_is_list($value['position'][$field]));
                    foreach ($value['position'][$field] as $id) {
                        $this->require($oid($id));
                    }
                }
                $this->require($value['position']['frontier'] !== []);
            }
        }

        return $value;
    }
}
