{extends file='page.tpl'}

{block name='page_title'}Odstúpenie od zmluvy{/block}

{block name='page_content'}
<div class="odzw">
  {if $odzw_receipt}
    <section class="odzw-section odzw-receipt" aria-labelledby="odzw-receipt-title">
      <h2 id="odzw-receipt-title">Oznámenie sme prijali</h2>
      <dl>
        <dt>Číslo podania</dt>
        <dd>{$odzw_receipt.number|escape:'html':'UTF-8'}</dd>
        <dt>Čas podania</dt>
        <dd>{$odzw_receipt.time|escape:'html':'UTF-8'}</dd>
      </dl>
      {if $odzw_receipt.email_accepted}
        <p>Potvrdenie sme odoslali na zadanú e-mailovú adresu.</p>
      {else}
        <p>Podanie je uložené. E-mailové potvrdenie sa zatiaľ nepodarilo odoslať.</p>
      {/if}
    </section>
  {else}
    {if $odzw_errors}
      <div class="alert alert-danger" role="alert">
        <ul>{foreach $odzw_errors as $odzw_error}<li>{$odzw_error|escape:'html':'UTF-8'}</li>{/foreach}</ul>
      </div>
    {/if}
    {if $odzw_notice}<p class="alert alert-info" role="status">{$odzw_notice|escape:'html':'UTF-8'}</p>{/if}
    <form method="post" id="odzw-form" action="{$odzw_action|escape:'html':'UTF-8'}" data-account="{if $odzw_account}1{else}0{/if}">
      <input type="hidden" name="withdrawal_token" value="{$odzw_token|escape:'html':'UTF-8'}">
      <input type="hidden" name="request_key" value="{$odzw_request_key|escape:'html':'UTF-8'}">
      {if $odzw_item_grant}
        <input type="hidden" name="item_grant" value="{$odzw_item_grant|escape:'html':'UTF-8'}">
      {/if}

      {if $odzw_account}
        <fieldset class="odzw-section">
          <legend>Objednávka</legend>
          {if $odzw_orders}
            <p class="odzw-hint">Označenie vychádza z nastavených {$odzw_days|intval} dní od zaznamenania stavu Doručené. Je orientačné a podanie môžete odoslať pri každej objednávke.</p>
            <div class="odzw-orders">
              {foreach $odzw_orders as $odzw_order}
                <label class="odzw-order odzw-order--{$odzw_order.deadline_state|escape:'html':'UTF-8'}">
                  <input type="radio" name="id_order" value="{$odzw_order.id_order|intval}"{if $odzw_order_id == $odzw_order.id_order} checked{/if} required>
                  <span><strong>#{$odzw_order.id_order|intval} · {$odzw_order.reference|escape:'html':'UTF-8'}</strong>
                    <small>{$odzw_order.date_add|date_format:'%d.%m.%Y'|escape:'html':'UTF-8'}</small>
                  </span>
                  <span class="odzw-deadline">
                    {if $odzw_order.deadline_state == 'expired'}Po orientačnej lehote
                    {elseif $odzw_order.deadline_state == 'active'}V orientačnej lehote
                    {else}Doručenie neevidované{/if}
                  </span>
                </label>
              {/foreach}
            </div>
            <button type="submit" class="btn btn-outline-primary odzw-load" name="withdrawal_action" value="load_order" formnovalidate>Načítať položky</button>
          {else}
            <p>Pod týmto účtom zatiaľ neevidujeme žiadnu objednávku.</p>
          {/if}
          <p class="odzw-manual-link"><a href="{$odzw_manual_url|escape:'html':'UTF-8'}">Objednávku nevidím, vyplním ju ručne</a></p>
        </fieldset>
      {/if}

      <fieldset class="odzw-section">
        <legend>Kontaktné údaje</legend>
        <div class="odzw-grid">
          <label for="odzw-first-name">Meno
            <input id="odzw-first-name" class="form-control" name="first_name" autocomplete="given-name" maxlength="120" value="{$odzw_first_name|escape:'html':'UTF-8'}" required>
          </label>
          <label for="odzw-last-name">Priezvisko
            <input id="odzw-last-name" class="form-control" name="last_name" autocomplete="family-name" maxlength="120" value="{$odzw_last_name|escape:'html':'UTF-8'}" required>
          </label>
          <label for="odzw-email" class="odzw-full">E-mail na potvrdenie
            <input id="odzw-email" class="form-control" name="email" type="email" autocomplete="email" maxlength="254" value="{$odzw_email|escape:'html':'UTF-8'}" required>
          </label>
        </div>
      </fieldset>

      {if !$odzw_account}
        <fieldset class="odzw-section">
          <legend>Objednávka</legend>
          <label for="odzw-order-number">ID alebo referencia objednávky</label>
          <input id="odzw-order-number" class="form-control" name="order_number" maxlength="120" value="{$odzw_order_number|escape:'html':'UTF-8'}"{if !$odzw_allow_unmatched} required{/if}>
          {if !$odzw_items}
            <details class="odzw-verify"{if $odzw_notice || $odzw_errors} open{/if}>
              <summary>Načítať položky z objednávky</summary>
              <p>Použite ID alebo referenciu a e-mail z objednávky.</p>
              {if $odzw_guest_method == 'email'}
                <div class="odzw-method">
                  <h3>Kód z e-mailu</h3>
                  <button type="submit" class="btn btn-outline-primary" name="withdrawal_action" value="request_code" formnovalidate>Poslať kód</button>
                  <div class="odzw-code">
                    <label for="odzw-code">Šesťmiestny kód
                      <input id="odzw-code" class="form-control" name="verification_code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}">
                    </label>
                    <button type="submit" class="btn btn-outline-primary" name="withdrawal_action" value="verify_code" formnovalidate>Overiť kód a načítať</button>
                  </div>
                </div>
              {elseif $odzw_guest_method == 'postcode'}
                <div class="odzw-method">
                  <div class="odzw-code">
                    <label for="odzw-postcode">PSČ z dodacej alebo fakturačnej adresy
                      <input id="odzw-postcode" class="form-control" name="order_postcode" autocomplete="postal-code" maxlength="32">
                    </label>
                    <button type="submit" class="btn btn-outline-primary" name="withdrawal_action" value="verify_postcode" formnovalidate>Overiť PSČ a načítať</button>
                  </div>
                </div>
              {elseif $odzw_guest_method == 'basic'}
                <div class="odzw-method">
                  <button type="submit" class="btn btn-outline-primary" name="withdrawal_action" value="lookup_basic" formnovalidate>Načítať položky</button>
                </div>
              {/if}
            </details>
          {/if}
          {if $odzw_allow_unmatched && !$odzw_items}
            <div class="odzw-verify">
              <label for="odzw-order-details">Doplňujúce údaje k objednávke</label>
              <textarea id="odzw-order-details" class="form-control" name="order_details" rows="3" maxlength="500" aria-describedby="odzw-order-details-help">{$odzw_order_details|escape:'html':'UTF-8'}</textarea>
              <p class="odzw-hint" id="odzw-order-details-help">Ak nepoznáte číslo objednávky, uveďte napríklad číslo faktúry alebo približný dátum nákupu a názov tovaru.</p>
            </div>
          {elseif $odzw_order_details}
            <input type="hidden" name="order_details" value="{$odzw_order_details|escape:'html':'UTF-8'}">
          {/if}
        </fieldset>
      {/if}

      {if $odzw_account || $odzw_items}
        <fieldset class="odzw-section">
          <legend>Položky, ktorých sa odstúpenie týka</legend>
          <p class="odzw-hint">Označte položky a podľa potreby upravte množstvo.</p>
          <p id="odzw-items-message" role="status">{if !$odzw_items && $odzw_account}Po výbere objednávky sa zobrazia jej položky.{/if}</p>
          <div id="odzw-items" class="odzw-items">
            {foreach $odzw_items as $odzw_item}
              <div class="odzw-item">
                <label>
                  <input type="checkbox" name="items[{$odzw_item.id|intval}]" value="1"{if isset($odzw_selected[$odzw_item.id])} checked{/if}>
                  <span>{$odzw_item.name|escape:'html':'UTF-8'}</span>
                </label>
                <label class="odzw-quantity">Množstvo
                  <input class="form-control" type="number" inputmode="numeric" min="1" max="{$odzw_item.quantity|intval}" name="quantities[{$odzw_item.id|intval}]" value="{if isset($odzw_quantities[$odzw_item.id])}{$odzw_quantities[$odzw_item.id]|intval}{else}{$odzw_item.quantity|intval}{/if}">
                </label>
              </div>
            {/foreach}
          </div>
        </fieldset>
      {/if}

      {if $odzw_allow_manual}
        <fieldset class="odzw-section">
          <legend>Ručné vyplnenie položiek</legend>
          {if !$odzw_account && !$odzw_items && $odzw_allow_unmatched}
            <p class="odzw-hint">Odstúpenie môžete podať aj vtedy, keď sa položky nepodarí načítať.</p>
          {/if}
          {if !$odzw_account && $odzw_items}
            <label class="odzw-manual-choice"><input type="checkbox" name="manual_entry" value="1"{if $odzw_manual} checked{/if}> Namiesto výberu položiek použijem ručný opis</label>
          {/if}
          <label for="odzw-manual-items">Položky a množstvo</label>
          <textarea id="odzw-manual-items" class="form-control" name="manual_items" rows="4" maxlength="4000" aria-describedby="odzw-manual-help">{$odzw_manual_items|escape:'html':'UTF-8'}</textarea>
          <p class="odzw-hint" id="odzw-manual-help">Pri odstúpení od celej objednávky stačí napísať „Celá objednávka“.</p>
        </fieldset>
      {/if}

      {if !$odzw_account || $odzw_orders}
        <button type="submit" class="btn btn-primary odzw-confirm" name="withdrawal_action" value="submit">Potvrdiť odstúpenie od zmluvy</button>
      {/if}
    </form>
  {/if}
</div>
{/block}
