@php($members = app(\App\Website\MemberCount::class)->get())
@if($members > 0)
<div class="h-members">
    <span class="h-members-icon" aria-hidden="true">{!! $icon['users'] !!}</span>
    <p><strong><b>{{ number_format($members, 0, ',', $locale === 'en' ? ',' : '.') }}</b> {{ $members === 1 ? $c['members_one'] : $c['members'] }}</strong> <span>{{ $c['members_sub'] }}</span></p>
</div>
@endif
