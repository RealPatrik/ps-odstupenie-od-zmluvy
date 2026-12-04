{if $odzw_placement == 'account'}
  <a class="col-lg-4 col-md-6 col-xs-12" href="{$odzw_link|escape:'html':'UTF-8'}">
    <span class="link-item">Odstúpiť od zmluvy tu</span>
  </a>
{elseif $odzw_placement == 'order'}
  <p><a class="btn btn-outline-primary" href="{$odzw_link|escape:'html':'UTF-8'}">Odstúpiť od zmluvy tu</a></p>
{else}
  <p class="col-12"><a href="{$odzw_link|escape:'html':'UTF-8'}"><strong>Odstúpiť od zmluvy tu</strong></a></p>
{/if}
