<?php

namespace App\Tenancy;

use App\Models\PosDevice;

class PosDeviceContext
{
    private ?PosDevice $device = null;

    public function set(?PosDevice $device): void
    {
        $this->device = $device;
    }

    public function get(): ?PosDevice
    {
        return $this->device;
    }

    public function id(): ?int
    {
        return $this->device?->getKey();
    }

    public function has(): bool
    {
        return $this->device !== null;
    }

    public function forget(): void
    {
        $this->device = null;
    }
}
