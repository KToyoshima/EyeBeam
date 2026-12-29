<?php

namespace EyeBeam\Simulation;

use Illuminate\Config\Repository;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Client\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Testing\Fakes\QueueFake;
use Symfony\Component\Mime\Address;

/**
 * Holds back everything that a project would send or store outside its database
 * and keeps a list of it. Like the simulation databases, this changes the
 * running process for good.
 */
class OutsideWorld
{
    /** @var list<array{kind: string, description: string}> */
    private array $capturedMessages = [];

    private int $numberOfJobsReported = 0;

    private ?QueueFake $queue = null;

    public function __construct(
        private readonly Repository $configuration,
        private readonly Dispatcher $events,
    ) {}

    public function holdBackEverything(string $workingFolder): void
    {
        $this->holdBackMail();
        $this->holdBackNotifications();
        $this->holdBackWebRequests();
        $this->keepFilesIn($workingFolder);
        $this->keepCacheSeparate();

        $this->queue = Queue::fake();
        $this->configuration->set('broadcasting.default', 'null');

        // Laravel Scout would update a real search service.
        if ($this->configuration->has('scout')) {
            $this->configuration->set('scout.driver', 'null');
        }
    }

    /**
     * @return list<array{kind: string, description: string}> What was held back since the last call.
     */
    public function takeCapturedMessages(): array
    {
        $queuedJobs = array_merge(...array_values($this->queue?->pushedJobs() ?? []));

        foreach (array_slice($queuedJobs, $this->numberOfJobsReported) as $queuedJob) {
            $job = $queuedJob['job'];
            $this->capture('job', $this->describeJob($job));
        }

        $this->numberOfJobsReported = count($queuedJobs);

        $capturedMessages = $this->capturedMessages;
        $this->capturedMessages = [];

        return $capturedMessages;
    }

    private function capture(string $kind, string $description): void
    {
        $this->capturedMessages[] = ['kind' => $kind, 'description' => $description];
    }

    private function describeJob(mixed $job): string
    {
        if (! is_object($job)) {
            return (string) $job;
        }

        // Queued listeners, emails and notifications are wrapped in a job of Laravel.
        $wrappedContent = $job->class ?? $job->mailable ?? $job->notification ?? $job;

        return is_object($wrappedContent) ? $wrappedContent::class : (string) $wrappedContent;
    }

    private function holdBackMail(): void
    {
        foreach (array_keys($this->configuration->get('mail.mailers', [])) as $mailerName) {
            $this->configuration->set("mail.mailers.{$mailerName}", ['transport' => 'array']);
        }

        Mail::forgetMailers();

        $this->events->listen(MessageSending::class, function (MessageSending $event): bool {
            $recipients = implode(', ', array_map(
                fn (Address $recipient): string => $recipient->getAddress(),
                $event->message->getTo(),
            ));
            $this->capture('email', "\"{$event->message->getSubject()}\" to {$recipients}");

            return false;
        });
    }

    private function holdBackNotifications(): void
    {
        $this->events->listen(NotificationSending::class, function (NotificationSending $event): ?bool {
            // These are rows in the simulation database, so they can be written.
            if ($event->channel === 'database') {
                return null;
            }

            $this->capture('notification', $event->notification::class." by {$event->channel}");

            return false;
        });
    }

    private function holdBackWebRequests(): void
    {
        Http::fake(function (Request $request) {
            $this->capture('web request', "{$request->method()} {$request->url()}");

            return Http::response();
        });
    }

    private function keepFilesIn(string $workingFolder): void
    {
        foreach (array_keys($this->configuration->get('filesystems.disks', [])) as $diskName) {
            $this->configuration->set("filesystems.disks.{$diskName}", [
                'driver' => 'local',
                'root' => $workingFolder.'/files/'.md5((string) $diskName),
                'url' => '/simulation-files',
                'throw' => true,
            ]);
            Storage::forgetDisk($diskName);
        }
    }

    private function keepCacheSeparate(): void
    {
        foreach (array_keys($this->configuration->get('cache.stores', [])) as $storeName) {
            $this->configuration->set("cache.stores.{$storeName}", ['driver' => 'array']);
            Cache::purge($storeName);
        }

        if ($this->configuration->has('database.redis')) {
            $this->configuration->set('database.redis.options.prefix', 'eyebeam_simulation:');
            app()->forgetInstance('redis');
            Redis::clearResolvedInstance('redis');
        }
    }
}
