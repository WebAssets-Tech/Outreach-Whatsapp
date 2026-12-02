<?php

namespace App\Models\WaWeb;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class WaDevice extends Model
{
    protected $table   = 'wa-devices';
    protected $guarded = ['id'];

    protected $casts = [
        'last_connected_at'      => 'datetime',
        'last_health_check_at'   => 'datetime',
        'auto_sync_enabled'      => 'boolean',
        'sync_download_messages' => 'boolean',
        'sync_chats_limit'       => 'integer',
        'sync_messages_limit'    => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function (WaDevice $device) {
            static::purgeDeviceData([(int) $device->id]);
        });
    }

    /**
     * Remove chats, messages, and unreferenced media belonging to one or more device IDs.
     */
    public static function purgeDeviceData(array $deviceIds): array
    {
        $deviceIds = array_values(array_filter(array_map('intval', $deviceIds)));
        if (empty($deviceIds)) {
            return ['messages' => 0, 'chats' => 0, 'files' => 0];
        }

        $mediaPaths = WaWebMessage::whereIn('wa_device_id', $deviceIds)
            ->whereNotNull('media_path')
            ->distinct()
            ->pluck('media_path')
            ->all();

        $deletedMessages = WaWebMessage::whereIn('wa_device_id', $deviceIds)->delete();
        $deletedChats    = WaWebChat::whereIn('wa_device_id', $deviceIds)->delete();

        DB::table('wa-web-customers')->whereIn('wa_device_id', $deviceIds)->update(['wa_device_id' => null]);
        DB::table('wa-web-auto-replies')->whereIn('wa_device_id', $deviceIds)->update(['wa_device_id' => null]);

        $deletedFiles = 0;
        foreach ($mediaPaths as $relPath) {
            $stillReferenced = WaWebMessage::where('media_path', $relPath)->exists();
            if ($stillReferenced) {
                continue;
            }
            $absPath = public_path($relPath);
            if ($absPath && file_exists($absPath) && is_file($absPath) && @unlink($absPath)) {
                $deletedFiles++;
            }
        }

        return [
            'messages' => $deletedMessages,
            'chats'    => $deletedChats,
            'files'    => $deletedFiles,
        ];
    }

    /**
     * Clean up any orphaned chats/messages whose device row no longer exists.
     */
    public static function cleanupOrphanedChatData(): array
    {
        $existingIds = static::query()->pluck('id')->all();
        $orphanIds = collect()
            ->merge(WaWebChat::when(!empty($existingIds), fn ($q) => $q->whereNotIn('wa_device_id', $existingIds))->distinct()->pluck('wa_device_id'))
            ->merge(WaWebMessage::when(!empty($existingIds), fn ($q) => $q->whereNotIn('wa_device_id', $existingIds))->distinct()->pluck('wa_device_id'))
            ->unique()
            ->values()
            ->all();

        return static::purgeDeviceData($orphanIds);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chats()
    {
        return $this->hasMany(WaWebChat::class, 'wa_device_id');
    }

    public function isAuthenticated(): bool
    {
        return $this->status === 'authenticated';
    }
}
