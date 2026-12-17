{if $error}
    <div class="alert alert-warning">{$error|escape}</div>
{elseif $notice}
    <div class="alert alert-success">{$notice|escape}</div>
{elseif $quote}
    <h3>{$quote.product|escape} #{$quote.service|escape}</h3>
    <p>Current fee: {$quote.amount|escape} {$quote.currency|escape} ({$quote.current|escape}).
        Next due date: {$quote.due|escape}.</p>
    <p>Nothing is charged today. The new rate applies to the next renewal.
        Prices exclude additional taxes and fees. Savings compare equal periods at your current rate.</p>
    <form method="post">
        <input type="hidden" name="token" value="{$token|escape}">
        <input type="hidden" name="ssc" value="{$nonce|escape}">
        <input type="hidden" name="quote" value="{$quote.fingerprint|escape}">
        <div class="table-responsive">
            <table class="table">
                <thead><tr><th>New term</th><th>Renewal ({$quote.currency|escape})</th><th>Per month</th><th>Saving per new term</th></tr></thead>
                <tbody>
                {foreach $quote.offers as $term => $offer}
                    <tr>
                        <td><label><input required type="radio" name="term" value="{$term|escape}"> {$term|escape}</label></td>
                        <td>{$offer.price|escape}</td><td>{$offer.monthly|escape}</td>
                        <td>{if $offer.saving}<strong class="text-success">Save {$offer.saving|escape} {$quote.currency|escape}</strong>{else}—{/if}</td>
                    </tr>
                {/foreach}
                </tbody>
            </table>
        </div>
        <p><label><input type="checkbox" name="confirm" value="1" required> I agree to the selected renewal price and billing cycle.</label></p>
        <button class="btn btn-primary" type="submit">{if $review}Request change{else}Confirm change{/if}</button>
    </form>
{/if}
