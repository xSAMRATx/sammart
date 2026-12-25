<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Setting extends Model
{
 protected $fillable = ['key','value'];
 // One source for shop defaults; admin settings rows override these.
 public const DEFAULTS = ['shop_name'=>'SamMart','currency_code'=>'BDT','currency_symbol'=>'Tk','delivery_charge'=>'80','free_delivery_above'=>'2000'];
 public static function get(string $key, ?string $default = null): ?string
 {
   return static::query()->where('key',$key)->value('value') ?? $default ?? self::DEFAULTS[$key] ?? null;
 }
 public static function set(string $key, ?string $value): void
 {
   static::query()->updateOrCreate(['key'=>$key],['value'=>$value]);
 }
}
