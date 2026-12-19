<style>
    .lb-summary { display: grid; gap: 1rem; }
    .lb-summary__message { color: #64748b; font-size: 0.95rem; }
    .lb-summary__hero {
        display: grid; gap: 1rem; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    }
    .lb-summary__card {
        border-radius: 1rem; padding: 1.25rem; background: #ffffff;
        border: 1px solid #e2e8f0; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
    }
    .lb-summary__card--primary {
        background: linear-gradient(135deg, #4f46e5, #6366f1); border-color: transparent; color: #ffffff;
    }
    .lb-summary__card--danger { background: #fef2f2; border-color: #fecaca; color: #b91c1c; }
    .lb-summary__label { font-size: 0.85rem; opacity: 0.85; }
    .lb-summary__value { font-size: 2rem; font-weight: 700; line-height: 1.2; margin-top: 0.25rem; }
    .lb-summary__unit { font-size: 0.85rem; opacity: 0.8; }
    .lb-summary__details {
        display: grid; gap: 0.75rem; grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    }
    .lb-summary__detail { font-size: 0.9rem; color: #475569; }
    .lb-summary__detail strong { display: block; font-size: 1.1rem; color: #0f172a; }
    .dark .lb-summary__message, .dark .lb-summary__detail { color: #94a3b8; }
    .dark .lb-summary__detail strong { color: #e2e8f0; }
    .dark .lb-summary__card:not(.lb-summary__card--primary):not(.lb-summary__card--danger) {
        background: #0f172a; border-color: #1e293b;
    }
</style>

@if ($state === 'incomplete')
    <p class="lb-summary__message">اختر الموظف ونوع الإجازة وتاريخ البداية لعرض الرصيد.</p>
@elseif ($state === 'missing')
    <p class="lb-summary__message">لا يوجد رصيد لهذا الموظف ونوع الإجازة في فترة الاستحقاق الحالية.</p>
@else
    @php
        $remainingToday = $balance->remaining_days;
        $afterRequest = $remainingToday - $requestedDays;
    @endphp

    <div class="lb-summary">
        <div class="lb-summary__hero">
            <div class="lb-summary__card lb-summary__card--primary">
                <div class="lb-summary__label">الرصيد المتاح حاليًا</div>
                <div class="lb-summary__value">{{ number_format($remainingToday, 2) }}</div>
                <div class="lb-summary__unit">يوم</div>
            </div>

            <div class="lb-summary__card {{ $afterRequest < 0 ? 'lb-summary__card--danger' : '' }}">
                <div class="lb-summary__label">الرصيد بعد هذا الطلب</div>
                <div class="lb-summary__value">{{ number_format($afterRequest, 2) }}</div>
                <div class="lb-summary__unit">
                    {{ $afterRequest < 0 ? 'الطلب يتجاوز الرصيد المتاح' : 'يوم' }}
                </div>
            </div>

            <div class="lb-summary__card">
                <div class="lb-summary__label">المطلوب في هذا الطلب</div>
                <div class="lb-summary__value">{{ number_format($requestedDays, 2) }}</div>
                <div class="lb-summary__unit">يوم</div>
            </div>
        </div>

        <div class="lb-summary__details lb-summary__card">
            <div class="lb-summary__detail">الاستحقاق السنوي<strong>{{ number_format((float) $balance->entitled_days, 2) }}</strong></div>
            <div class="lb-summary__detail">المستحق حتى اليوم<strong>{{ number_format($balance->accrued_days, 2) }}</strong></div>
            <div class="lb-summary__detail">الرصيد الافتتاحي<strong>{{ number_format((float) $balance->opening_balance_days, 2) }}</strong></div>
            <div class="lb-summary__detail">المستخدم<strong>{{ number_format((float) $balance->used_days, 2) }}</strong></div>
            <div class="lb-summary__detail">التعديلات<strong>{{ number_format((float) $balance->adjustment_days, 2) }}</strong></div>
        </div>
    </div>
@endif
