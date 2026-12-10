<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Superadmin-managed configuration. Every value is encrypted at rest.
 */
class Setting extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'value'];

    /** Setting key => the config key it overrides. */
    private const array CONFIG_MAP = [
        'recaptcha.enabled' => 'services.recaptcha.enabled',
        'recaptcha.site_key' => 'services.recaptcha.site_key',
        'recaptcha.secret_key' => 'services.recaptcha.secret_key',
        'google.enabled' => 'services.google.enabled',
        'google.client_id' => 'services.google.client_id',
        'google.client_secret' => 'services.google.client_secret',
        'facebook.enabled' => 'services.facebook.enabled',
        'facebook.client_id' => 'services.facebook.client_id',
        'facebook.client_secret' => 'services.facebook.client_secret',
        'smtp.host' => 'mail.mailers.smtp.host',
        'smtp.port' => 'mail.mailers.smtp.port',
        'smtp.username' => 'mail.mailers.smtp.username',
        'smtp.password' => 'mail.mailers.smtp.password',
        'smtp.scheme' => 'mail.mailers.smtp.scheme',
        'smtp.from_address' => 'mail.from.address',
        'smtp.from_name' => 'mail.from.name',
    ];

    protected function casts(): array
    {
        return ['value' => 'encrypted'];
    }

    public static function get(string $key): ?string
    {
        return static::query()->find($key)?->value;
    }

    public static function put(string $key, ?string $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** Overrides config with saved settings; anything not saved keeps its .env value. */
    public static function applyToConfig(): void
    {
        try {
            $settings = static::query()->whereIn('key', array_keys(self::CONFIG_MAP))->get();

            foreach ($settings as $setting) {
                if (filled($setting->value)) {
                    config([self::CONFIG_MAP[$setting->key] => $setting->value]);
                }
            }

            if ($settings->contains(fn (self $setting): bool => $setting->key === 'smtp.host' && filled($setting->value))) {
                config(['mail.default' => 'smtp']);
            }
        } catch (Throwable $exception) {
            // Before the first migration there is no table, and the app must still boot.
            if (! app()->runningInConsole()) {
                report($exception);
            }
        }
    }
}
