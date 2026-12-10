<?php

namespace Hgabka\EmailBundle\Enum;

abstract class QueueStatusEnum
{
    public const string STATUS_INIT = 'init';
    public const string STATUS_ELKULDVE = 'elkuldve';
    public const string STATUS_HIBA = 'hiba';
    public const string STATUS_SIKERTELEN = 'sikertelen';
    public const string STATUS_VISSZAPATTANT = 'visszapattant';

    /**
     * @var array<int|string, string> user friendly named type
     */
    protected static array $statusName = [
        self::STATUS_INIT => 'Létrehozva',
        self::STATUS_ELKULDVE => 'Elküldve',
        self::STATUS_HIBA => 'Hiba',
        self::STATUS_SIKERTELEN => 'Sikertelen',
        self::STATUS_VISSZAPATTANT => 'Sikertelen',
    ];

    public static function getStatusName(string $statusShortName): string
    {
        if (!isset(static::$statusName[$statusShortName])) {
            return "Unknown type ($statusShortName)";
        }

        return static::$statusName[$statusShortName];
    }

    /**
     * @return array<string>
     */
    public static function getAvailableStatuses(): array
    {
        return [
            self::STATUS_INIT,
            self::STATUS_ELKULDVE,
            self::STATUS_HIBA,
            self::STATUS_SIKERTELEN,
            self::STATUS_VISSZAPATTANT,
        ];
    }
}
