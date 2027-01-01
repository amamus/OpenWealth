<?php
declare(strict_types=1);

namespace OpenWealth\Domain\Model;

enum ValidationSeverity: string
{
    case Error = 'error';
    case MissingInformation = 'missing_information';
}
