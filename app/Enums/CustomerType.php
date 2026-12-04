<?php

namespace App\Enums;

enum CustomerType: string
{
    case Busol = 'Busol';
    case Broadband = 'Broadband';
    case Metro = 'Metro';
    case DarkFiber = 'Dark Fiber';
    case Collocation = 'Collocation';
    case Other = 'Other';

    public function label(): string
    {
        return $this->value;
    }
}
