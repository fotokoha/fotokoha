<?php

declare(strict_types=1);

namespace Fotokoha\Application\UseCase\Maintenance;

use Fotokoha\Application\Port\ChunkStore;
use Fotokoha\Application\Port\Clock;
use Fotokoha\Application\Port\PendingUploadRepository;

/**
 * Removes unfinished uploads that were started more than 24 hours ago.
 */
final readonly class CleanUpStaleUploadsHandler
{
    public function __construct(
        private PendingUploadRepository $pendingUploads,
        private ChunkStore $chunks,
        private Clock $clock,
    ) {
    }

    /**
     * @return int number of removed uploads
     */
    public function __invoke(): int
    {
        $now = $this->clock->now();
        $removed = 0;

        foreach ($this->pendingUploads->all() as $upload) {
            if ($upload->isStaleAt($now)) {
                $this->chunks->discard($upload->id());
                $this->pendingUploads->remove($upload);
                ++$removed;
            }
        }

        return $removed;
    }
}
