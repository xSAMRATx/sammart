<?php
namespace App\Services;
use App\Models\Order;
use App\Models\Setting;
use Illuminate\Http\Response;
class InvoiceService
{
 public function download(Order $order): Response
 {
  $order->loadMissing(['items','user']);
  return response($this->pdf($order), 200, [
   'Content-Type' => 'application/pdf',
   'Content-Disposition' => 'attachment; filename="invoice-'.$order->order_code.'.pdf"',
  ]);
 }
 public function pdf(Order $order): string
 {
  $shop = Setting::get('shop_name', config('app.name', 'SamMart'));
  $currency = Setting::get('currency_symbol', Setting::get('currency_code', ''));
  $lines = [
   [$shop, 22, true], ['Invoice '.$order->order_code, 15, true],
   ['Date: '.$order->created_at?->format('Y-m-d H:i'), 11, false],
   ['Status: '.$order->status->label().' | Payment: '.strtoupper($order->payment_method->value).' / '.$order->payment_status->value, 11, false], ['', 11, false],
   ['Bill to: '.$order->customer_name.' ('.$order->customer_phone.')', 11, true],
   [$order->shipping_address.', '.$order->city, 11, false], ['', 11, false],
   ['Items', 13, true],
  ];
  foreach ($order->items as $item) {
   $name = $item->product_name.($item->variant_name ? ' ('.$item->variant_name.')' : '');
   $lines[] = [$name.'  x'.$item->quantity.'  @ '.$this->money($currency, $item->price).'  =  '.$this->money($currency, $item->line_total), 11, false];
  }
  $lines[] = ['', 11, false];
  $lines[] = ['Subtotal: '.$this->money($currency, $order->subtotal), 11, false];
  if ((float) $order->discount > 0) $lines[] = ['Discount'.($order->coupon_code ? ' ('.$order->coupon_code.')' : '').': -'.$this->money($currency, $order->discount), 11, false];
  $lines[] = ['Delivery: '.((float) $order->delivery_charge === 0.0 ? 'FREE' : $this->money($currency, $order->delivery_charge)), 11, false];
  $lines[] = ['Total: '.$this->money($currency, $order->total), 14, true];
  $lines[] = ['', 11, false];
  $lines[] = ['Thank you for shopping with '.$shop.'.', 11, false];
  return $this->render($lines);
 }
 private function money(?string $currency, mixed $amount): string
 {
  return trim(($currency ? $currency.' ' : '').number_format((float) $amount, 2));
 }
 private function render(array $lines): string
 {
  $pages = array_chunk($lines, 42);
  $objects = [];
  $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
  $kids = [];
  foreach ($pages as $i => $_) $kids[] = (4 + $i * 2).' 0 R';
  $objects[] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pages).' >>';
  $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
  foreach ($pages as $pageLines) {
   $content = "BT 48 800 Td\n";
   foreach ($pageLines as [$text, $size, $bold]) {
    $content .= '/F1 '.$size." Tf\n";
    if ($bold) $content .= "2 Tr 0.35 w\n"; else $content .= "0 Tr\n";
    $content .= '('.$this->escape($this->wrap($text)).") Tj 0 -".max(16, $size + 6)." Td\n";
   }
   $content .= "ET\n";
   $contentId = count($objects) + 2;
   $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents '.$contentId.' 0 R >>';
   $objects[] = '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream';
  }
  $pdf = "%PDF-1.4\n";
  $offsets = [];
  foreach ($objects as $i => $object) {
   $offsets[] = strlen($pdf);
   $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
  }
  $xref = strlen($pdf);
  $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
  foreach ($offsets as $offset) $pdf .= sprintf("%010d 00000 n \n", $offset);
  return $pdf.'trailer'."\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";
 }
 private function wrap(string $text): string
 {
  return strlen($text) > 92 ? substr($text, 0, 89).'...' : $text;
 }
 private function escape(string $text): string
 {
  $text = preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
  return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
 }
}
