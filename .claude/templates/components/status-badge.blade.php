{{--
    COMPONENT TEMPLATE: domain status badge. Pattern of components/{leads,offers,orders,agreements}/status-badge.blade.php.
    Copy to resources/views/components/{module}/status-badge.blade.php and use as
        <x-widgets.status-badge :status="$widget->status" />

    Requires the status enum (app/Enums/WidgetStatus.php) to provide:
        public function label(): string   // __('widgets.statuses.'.$this->value)
        public function badge(): array    // [tone, icon], e.g. self::Draft => ['outline', null], self::Done => ['dark', 'check']
        public static function options(): array  // value => label, for filter selects

    The data-* attribute lets feature tests and Dusk find the status without relying on text or colour.
--}}
@props(['status'])

{{-- Widget status: text label + icon, never colour alone. --}}
@php([$tone, $icon] = $status->badge())
<x-badge :tone="$tone" :icon="$icon" data-widget-status="{{ $status->value }}">{{ $status->label() }}</x-badge>
