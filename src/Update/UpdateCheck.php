<?php

declare(strict_types=1);

namespace Orbitrary\Comet\Update;

/** Match a Flex response to the installed build and the requested release channel. */
final readonly class UpdateCheck
{
    private const PROJECT = 'Avatars';
    private const STABLE = 'stable';
    private const VERSION = '/\A(?:0|[1-9][0-9]{0,8})(?:\.(?:0|[1-9][0-9]{0,8})){2}\z/';

    private function __construct(private string $version, private string $channel)
    {
    }

    /** Only the update setting selects a channel. An empty or missing setting selects stable. */
    public static function forBuild(string $installed, ?string $channel): ?self
    {
        $version = explode('-', $installed, 2)[0];
        if (null === $channel || '' === $channel) {
            $channel = self::STABLE;
        }
        if (!preg_match(self::VERSION, $version) || !preg_match('/\A[a-zA-Z0-9_][a-zA-Z0-9_.-]{0,63}\z/', $channel)) {
            return null;
        }

        return new self($version, $channel);
    }

    /** Stable releases use the bare version in the query and the stable key in the response. */
    public function parameter(): string
    {
        $suffix = self::STABLE === $this->channel ? '' : '-' . $this->channel;

        return self::PROJECT . '__v' . $this->version . $suffix;
    }

    /** Distinguish an empty result from a failed refresh so withdrawn notices disappear. */
    public function parse(string $json, int $status): ?UpdateNotice
    {
        $feed = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        $projects = $feed->projects ?? null;
        if (1 !== ($feed->schema ?? null) || !$projects instanceof \stdClass) {
            throw new \UnexpectedValueException('Invalid update response.');
        }

        $error = $feed->error ?? null;
        if (
            404 === $status && [] === (array) $projects
            && in_array($error, ['unknown_or_unpublished_channel', 'unknown_channel'], true)
        ) {
            return null;
        }
        if (200 !== $status || null !== $error) {
            throw new \UnexpectedValueException('Release check failed.');
        }
        if ([] === (array) $projects) {
            return null;
        }

        // A check returns a single project. Its storage key belongs to the configured catalog.
        $entries = (array) $projects;
        $project = reset($entries);
        if (
            1 !== count($entries) || self::PROJECT !== ($project->project ?? null)
            || !is_bool($project->active ?? null)
        ) {
            throw new \UnexpectedValueException('Invalid Avatars project.');
        }

        return $project->active ? $this->notice($project) : null;
    }

    /** Flex supplies the combined Markdown. Only a strictly newer numeric version can trigger a notice. */
    private function notice(\stdClass $project): ?UpdateNotice
    {
        $latest = $project->latest ?? null;
        if (!$latest instanceof \stdClass) {
            throw new \UnexpectedValueException('Missing release channels.');
        }
        if (!property_exists($latest, $this->channel)) {
            return null;
        }

        $release = $latest->{$this->channel};
        $version = $release->version ?? null;
        $notes = $release->changelog ?? '';
        if (!is_string($version) || !preg_match(self::VERSION, $version) || !is_string($notes)) {
            throw new \UnexpectedValueException('Invalid release metadata.');
        }
        if (version_compare($version, $this->version, '<=')) {
            return null;
        }

        $url = $release->download ?? $project->download ?? null;
        $download = is_string($url) && self::validUrl($url) ? $url : null;

        return new UpdateNotice($version, trim($notes), $download);
    }

    /** Accept HTTPS feed and download links without embedded credentials or fragments. */
    public static function validUrl(string $url): bool
    {
        return strlen($url) <= 2048 && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL)
            && null === parse_url($url, PHP_URL_USER) && 0 !== parse_url($url, PHP_URL_PORT)
            && !strpbrk($url, "\\#<>\"") && !preg_match('/%(?![0-9a-f]{2})/i', $url);
    }
}
