<?php

namespace ElliotPutt\SocialiteCloudflare;

enum Scope: string
{
    case OfflineAccess = 'offline_access';
    case UserDetailsRead = 'user-details.read';
    case AccountSettingsRead = 'account-settings.read';
    case WorkersEdit = 'workers-scripts.edit';
    case WorkersScriptsWrite = 'workers-scripts.write';
    case ContainersWrite = 'containers.write';
    case AiRead = 'ai.read';
    case AiWrite = 'ai.write';

    /**
     * @return list<self>
     */
    public static function defaults(): array
    {
        return [self::OfflineAccess, self::UserDetailsRead, self::AccountSettingsRead];
    }

    /**
     * @return list<self>
     */
    public static function workerContainers(): array
    {
        return [self::WorkersEdit, self::ContainersWrite];
    }

    /**
     * @return list<self>
     */
    public static function workersAi(): array
    {
        return [self::AiRead, self::AiWrite];
    }
}
