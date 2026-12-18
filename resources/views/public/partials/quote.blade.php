@if ($quote['state'] === 'decided')
    <section class="card quote">
        <p>{{ $quote['text'] }}</p>
    </section>
@else
    <section class="card quote">
        <p class="eyebrow">{{ $quote['kind_label'] }}</p>
        <p class="code">{{ $quote['code'] }}</p>
        @if ($quote['issued_on'])<p class="muted">{{ __('quotes.public.issued_on', ['date' => $quote['issued_on']]) }}</p>@endif

        <table class="lines">
            <thead>
                <tr>
                    <th>{{ __('quotes.public.description') }}</th>
                    <th class="num">{{ __('quotes.public.quantity') }}</th>
                    <th class="num">{{ __('quotes.public.amount') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($quote['lines'] as $line)
                    <tr>
                        <td>{{ $line['description'] }}<br><span class="muted">{{ $line['unit_price'] }}</span></td>
                        <td class="num">{{ $line['quantity'] }}</td>
                        <td class="num">{{ $line['line_total'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <table class="totals">
            @if ($quote['itemized'])
                <tr><td>{{ __('quotes.public.subtotal') }}</td><td class="num">{{ $quote['subtotal'] }}</td></tr>
                <tr><td>{{ __('quotes.public.vat', ['rate' => $quote['vat_rate']]) }}</td><td class="num">{{ $quote['vat_amount'] }}</td></tr>
            @endif
            <tr><td><strong>{{ __('quotes.public.total') }}</strong></td><td class="num"><strong>{{ $quote['total'] }}</strong></td></tr>
            @if ($quote['deduction_label'])
                <tr><td>{{ $quote['deduction_label'] }}</td><td class="num">- {{ $quote['deduction_amount'] }}</td></tr>
            @endif
            <tr class="due"><td>{{ __('quotes.public.amount_due') }}</td><td class="num">{{ $quote['amount_due'] }}</td></tr>
        </table>
        @if ($quote['prices_text'])<p class="muted">{{ $quote['prices_text'] }}</p>@endif

        @if ($quote['valid_until'])<p>{{ __('quotes.public.valid_until', ['date' => $quote['valid_until']]) }}</p>@endif
        @if ($quote['estimated_delivery_on'])<p>{{ __('quotes.public.estimated_delivery', ['date' => $quote['estimated_delivery_on']]) }}</p>@endif
        @if ($quote['notes_for_client'])<p class="pre">{{ $quote['notes_for_client'] }}</p>@endif

        @if ($quote['availability'] === 'expired')
            <p class="notice">{{ __('quotes.public.expired', ['date' => $quote['valid_until']]) }}</p>
        @elseif ($quote['availability'] === 'contact')
            <p class="notice">{{ __('quotes.public.contact_to_accept') }}</p>
        @endif

        @if ($quote['urls'])
            <form method="POST" action="{{ $quote['urls']['accept'] }}" class="decision">
                @csrf
                <input type="hidden" name="revision" value="{{ $quote['revision'] }}">
                <h2>{{ __('quotes.public.accept_heading') }}</h2>
                <label class="check"><input type="checkbox" name="confirmed" value="1" required> {{ __('quotes.public.confirm') }}</label>
                <button type="submit" class="button">{{ __('quotes.public.accept_button') }}</button>
            </form>

            <details class="decision">
                <summary>{{ __('quotes.public.reject_summary') }}</summary>
                <form method="POST" action="{{ $quote['urls']['reject'] }}">
                    @csrf
                    <input type="hidden" name="revision" value="{{ $quote['revision'] }}">
                    <label for="reason">{{ __('quotes.public.reject_reason') }}</label>
                    <textarea id="reason" name="reason" maxlength="500" rows="3"></textarea>
                    <button type="submit" class="button secondary">{{ __('quotes.public.reject_button') }}</button>
                </form>
            </details>
        @endif
    </section>
@endif
