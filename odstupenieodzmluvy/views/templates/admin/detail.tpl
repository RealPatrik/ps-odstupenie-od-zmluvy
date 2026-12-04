<div class="panel">
  <h3>Odstúpenie {$odzw_case.number|escape:'html':'UTF-8'}</h3>
  <p><a href="{$odzw_url|escape:'html':'UTF-8'}">Späť na zoznam</a></p>
  <dl>
    <dt>Zákazník</dt><dd>{$odzw_case.first_name|escape:'html':'UTF-8'} {$odzw_case.last_name|escape:'html':'UTF-8'}</dd>
    <dt>E-mail</dt><dd>{$odzw_case.email|escape:'html':'UTF-8'}</dd>
    <dt>Objednávka</dt>
    <dd>
      {if $odzw_order_url}<a href="{$odzw_order_url|escape:'html':'UTF-8'}">{$odzw_case.order_reference|escape:'html':'UTF-8'}</a>
      {else}{$odzw_case.order_reference|default:'Bez ID alebo referencie'|escape:'html':'UTF-8'} (bez priradenia k objednávke){/if}
    </dd>
    {if $odzw_case.order_details}
      <dt>Doplňujúce údaje k objednávke</dt>
      <dd style="white-space:pre-wrap;overflow-wrap:anywhere">{$odzw_case.order_details|escape:'html':'UTF-8'}</dd>
    {/if}
    <dt>Prijaté</dt><dd>{$odzw_case.time|escape:'html':'UTF-8'}</dd>
    <dt>Položky</dt><dd style="white-space:pre-wrap;overflow-wrap:anywhere">{$odzw_case.content|escape:'html':'UTF-8'}</dd>
    <dt>Stav</dt><dd>{$odzw_case.status_label|escape:'html':'UTF-8'}</dd>
  </dl>
</div>

<div class="panel">
  <h3>E-mailové potvrdenia</h3>
  <form method="post" action="{$odzw_case.url|escape:'html':'UTF-8'}">
    <p>Zákazník – {$odzw_case.customer_label|escape:'html':'UTF-8'}
      {if $odzw_case.customer_state != 'sent' && $odzw_can_edit}<button type="submit" class="btn btn-default" name="odzw_action" value="customer">Skúsiť znova</button>{/if}
    </p>
    <p>Obchod – {$odzw_case.admin_label|escape:'html':'UTF-8'}
      {if $odzw_case.admin_state != 'sent' && $odzw_can_edit}<button type="submit" class="btn btn-default" name="odzw_action" value="admin">Skúsiť znova</button>{/if}
    </p>
  </form>
</div>

<div class="panel">
  <h3>Spracovanie podania</h3>
  {if $odzw_can_edit}
    <form method="post" action="{$odzw_case.url|escape:'html':'UTF-8'}">
      <div class="form-group">
        <label for="odzw-status">Stav</label>
        <select id="odzw-status" class="form-control" name="status">
          {foreach $odzw_statuses as $value => $label}
            <option value="{$value|escape:'html':'UTF-8'}"{if $value == $odzw_case.status} selected{/if}>{$label|escape:'html':'UTF-8'}</option>
          {/foreach}
        </select>
      </div>
      <div class="form-group">
        <label for="odzw-note">Interná poznámka</label>
        <textarea id="odzw-note" class="form-control" name="note" rows="4" maxlength="4000">{$odzw_case.note|default:''|escape:'html':'UTF-8'}</textarea>
      </div>
      <button type="submit" class="btn btn-primary" name="odzw_action" value="save">Uložiť</button>
    </form>
  {else}
    <p style="white-space:pre-wrap">{$odzw_case.note|default:''|escape:'html':'UTF-8'}</p>
  {/if}
</div>
