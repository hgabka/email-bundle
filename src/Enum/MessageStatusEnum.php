<?php

namespace Hgabka\EmailBundle\Enum;

abstract class MessageStatusEnum
{
    public const string STATUS_INIT = 'init';
    public const string STATUS_KULDENDO = 'kuldendo';
    public const string STATUS_FOLYAMATBAN = 'folyamatban';
    public const string STATUS_ELKULDVE = 'elkuldve';

    /**
     * @var array<int|string, string> user friendly named type
     */
    protected static array $statusName = [
        self::STATUS_INIT => 'hg_email.statuses.init',
        self::STATUS_KULDENDO => 'hg_email.statuses.kuldendo',
        self::STATUS_FOLYAMATBAN => 'hg_email.statuses.folyamatban',
        self::STATUS_ELKULDVE => 'hg_email.statuses.elkuldve',
    ];

    public static function getStatusName(string $statusShortName): string
    {
        if (empty($statusShortName)) {
            return '';
        }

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
            self::STATUS_KULDENDO,
            self::STATUS_FOLYAMATBAN,
            self::STATUS_ELKULDVE,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function getStatusTextChoices(): array
    {
        $res = [];

        foreach (self::getAvailableStatuses() as $status) {
            $res[$status] = 'hg_email.statuses.' . $status;
        }

        return $res;
    }
}
