<?php

declare(strict_types=1);

namespace App\Touch;

use Symfony\Component\Lock\LockFactory;

final readonly class TouchLock
{
    private const string RESOURCE = 'touch';

    public function __construct(
        private LockFactory $locks,
    ) {
    }

    /**
     * @template T
     *
     * @param \Closure(): T $useTheTouch
     *
     * @return T
     */
    public function waitThenRun(\Closure $useTheTouch): mixed
    {
        $lock = $this->locks->createLock(self::RESOURCE);
        $lock->acquire(true);

        try {
            return $useTheTouch();
        } finally {
            $lock->release();
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $useTheTouch
     *
     * @return T|null
     */
    public function runUnlessBusy(\Closure $useTheTouch): mixed
    {
        $lock = $this->locks->createLock(self::RESOURCE);
        if (!$lock->acquire()) {
            return null;
        }

        try {
            return $useTheTouch();
        } finally {
            $lock->release();
        }
    }
}
