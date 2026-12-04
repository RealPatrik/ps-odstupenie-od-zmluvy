<div class="panel">
  <h3><i class="icon-list"></i> Odstúpenia od zmluvy</h3>
  <form method="get" class="form-inline" action="{$odzw_url|escape:'html':'UTF-8'}">
    <input type="hidden" name="controller" value="AdminOdstupenieodzmluvy">
    <input type="hidden" name="token" value="{$odzw_token|escape:'html':'UTF-8'}">
    <label for="odzw-reference">Číslo podania alebo objednávky</label>
    <input id="odzw-reference" type="search" class="form-control" name="reference" maxlength="120" value="{$odzw_filter|escape:'html':'UTF-8'}">
    <button class="btn btn-default" type="submit">Vyhľadať</button>
    <a class="btn btn-link" href="{$odzw_settings_url|escape:'html':'UTF-8'}">Nastavenia</a>
  </form>
  <div class="table-responsive">
    <table class="table">
      <thead><tr><th>Podanie</th><th>Objednávka</th><th>Zákazník</th><th>Prijaté</th><th>Stav</th><th>Potvrdenie zákazníkovi</th></tr></thead>
      <tbody>
        {foreach $odzw_rows as $row}
          <tr>
            <td><a href="{$row.url|escape:'html':'UTF-8'}">{$row.number|escape:'html':'UTF-8'}</a></td>
            <td>{$row.order_reference|default:'Bez ID alebo referencie'|escape:'html':'UTF-8'}</td>
            <td>{$row.first_name|escape:'html':'UTF-8'} {$row.last_name|escape:'html':'UTF-8'}</td>
            <td>{$row.time|escape:'html':'UTF-8'}</td>
            <td>{$row.status_label|escape:'html':'UTF-8'}</td>
            <td>{$row.customer_label|escape:'html':'UTF-8'}</td>
          </tr>
        {foreachelse}
          <tr><td colspan="6">Žiadne podania.</td></tr>
        {/foreach}
      </tbody>
    </table>
  </div>
  {if $odzw_pages > 1}
    <nav aria-label="Strany podaní">
      {if $odzw_page > 1}<a class="btn btn-default" href="{$odzw_previous|escape:'html':'UTF-8'}">Predchádzajúca</a>{/if}
      <span>Strana {$odzw_page|intval} z {$odzw_pages|intval}</span>
      {if $odzw_page < $odzw_pages}<a class="btn btn-default" href="{$odzw_next|escape:'html':'UTF-8'}">Nasledujúca</a>{/if}
    </nav>
  {/if}
</div>
