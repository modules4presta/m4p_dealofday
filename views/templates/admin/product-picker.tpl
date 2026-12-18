{**
 * m4p_dealofday
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<div class="m4p-field m4p-field--wide m4p-dod-picker" data-m4p-field data-m4p-dod-picker data-search-url="{$m4pDodPicker.search_url|escape:'html':'UTF-8'}"
  data-products="{$m4pDodPicker.products|escape:'html':'UTF-8'}"
  data-label-up="{l s='Move up' d='Modules.M4pdealofday.Admin'}"
  data-label-down="{l s='Move down' d='Modules.M4pdealofday.Admin'}"
  data-label-remove="{l s='Remove' d='Modules.M4pdealofday.Admin'}"
  data-label-none="{l s='No product found. Check the name or reference.' d='Modules.M4pdealofday.Admin'}"
  data-label-empty="{l s='No product chosen.' d='Modules.M4pdealofday.Admin'}">
  <label class="m4p-label" for="{$m4pDodPicker.id|escape:'html':'UTF-8'}-search">{$m4pDodPicker.label|escape:'html':'UTF-8'}</label>
  <input type="text" hidden name="{$m4pDodPicker.name|escape:'html':'UTF-8'}" value="{$m4pDodPicker.value|escape:'html':'UTF-8'}" data-m4p-dod-picker-value tabindex="-1" aria-hidden="true">
  <ol class="m4p-dod-picker__list" data-m4p-dod-picker-list></ol>
  <div class="m4p-dod-picker__search">
    <svg class="m4p-icon m4p-dod-picker__glass" aria-hidden="true" focusable="false"><use href="#m4pi-plus"/></svg>
    <input type="search" class="m4p-input" id="{$m4pDodPicker.id|escape:'html':'UTF-8'}-search" autocomplete="off" data-m4p-dod-picker-search
      placeholder="{l s='Add a product: search by name or reference' d='Modules.M4pdealofday.Admin'}"{if $m4pDodPicker.help} aria-describedby="{$m4pDodPicker.id|escape:'html':'UTF-8'}-help"{/if}>
    <ul class="m4p-dod-picker__results" data-m4p-dod-picker-results hidden></ul>
  </div>
  {if $m4pDodPicker.help}<p class="m4p-help" id="{$m4pDodPicker.id|escape:'html':'UTF-8'}-help">{$m4pDodPicker.help|escape:'html':'UTF-8'}</p>{/if}
</div>
