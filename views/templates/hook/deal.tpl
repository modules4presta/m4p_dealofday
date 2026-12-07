{**
 * m4p_dealofday
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<section class="m4p-deal" aria-labelledby="m4p-deal-title">
  <div class="m4p-deal__head">
    <h2 class="m4p-deal__title" id="m4p-deal-title">{$m4pDeal.title|escape:'html':'UTF-8'}</h2>
    {if $m4pDeal.all_label}
      <a class="m4p-deal__all" href="{$m4pDeal.all_url|escape:'html':'UTF-8'}">
        {$m4pDeal.all_label|escape:'html':'UTF-8'}
        {include file='module:m4p_dealofday/views/templates/hook/_icon.tpl' icon='arrow-right'}
      </a>
    {/if}
  </div>

  <div class="m4p-deal__layout{if !$m4pDeal.deal} m4p-deal__layout--list{elseif !$m4pDeal.products} m4p-deal__layout--solo{/if}">
    {if $m4pDeal.deal}
      {$deal = $m4pDeal.deal}
      {$product = $deal.product}
      {$clock = $deal.clock}
      <article class="m4p-deal__card" data-m4p-deal data-state="{if $clock.open}open{else}closed{/if}"
        data-to-close="{$clock.to_close|intval}" data-to-open="{$clock.to_open|intval}" data-open-length="{$clock.open_length|intval}"
        data-kicker-open="{$clock.kicker_open|escape:'html':'UTF-8'}" data-kicker-tomorrow="{$clock.kicker_tomorrow|escape:'html':'UTF-8'}"
        data-open-label="{$clock.open_label|escape:'html':'UTF-8'}" data-closed-text="{$clock.closed_text|escape:'html':'UTF-8'}"{if $deal.refresh} data-refresh{/if}>
        <div class="m4p-deal__top">
          <span class="m4p-deal__kicker" data-m4p-deal-kicker>{$clock.kicker|escape:'html':'UTF-8'}</span>
          <p class="m4p-deal__clock m4p-countdown">
            {include file='module:m4p_dealofday/views/templates/hook/_icon.tpl' icon='clock'}
            <time{if $clock.datetime} datetime="{$clock.datetime|escape:'html':'UTF-8'}"{/if}>{$clock.text|escape:'html':'UTF-8'}</time>
            <span data-m4p-deal-label>{$clock.label|escape:'html':'UTF-8'}</span>
          </p>
        </div>

        <a class="m4p-deal__media" href="{$product.url|escape:'html':'UTF-8'}" tabindex="-1" aria-hidden="true">
          {if $product.cover}
            {$image = $product.cover.bySize.large_default|default:$product.cover.large}
            <picture>
              {if isset($image.sources)}
                {foreach from=$image.sources key=format item=src}
                  {if $format != 'jpg'}<source type="image/{$format|escape:'html':'UTF-8'}" srcset="{$src|escape:'html':'UTF-8'}">{/if}
                {/foreach}
              {/if}
              <img src="{$image.url|escape:'html':'UTF-8'}" alt="" width="{$image.width|intval}" height="{$image.height|intval}" loading="lazy" decoding="async">
            </picture>
          {/if}
        </a>

        <div class="m4p-deal__body">
          {if $product.reference || $deal.ends}
            <p class="m4p-deal__meta">
              {if $product.reference}<span class="m4p-deal__reference">{$product.reference|escape:'html':'UTF-8'}</span>{/if}
              {if $deal.ends}<span class="m4p-deal__ends m4p-label m4p-label--warning">{$deal.ends|escape:'html':'UTF-8'}</span>{/if}
            </p>
          {/if}
          <h3 class="m4p-deal__name">
            <a href="{$product.url|escape:'html':'UTF-8'}">{$product.name|escape:'html':'UTF-8'}</a>
            {if $product.discount_type == 'percentage'}
              <span class="m4p-deal__off">{$product.discount_percentage|replace:'-':'−'|escape:'html':'UTF-8'}</span>
            {elseif $deal.show_price}
              <span class="m4p-deal__off">−{$product.discount_amount_to_display|escape:'html':'UTF-8'}</span>
            {/if}
          </h3>
          {if $deal.pack}<p class="m4p-deal__pack">{$deal.pack|escape:'html':'UTF-8'}</p>{/if}

          {if $deal.show_price}
            <p class="m4p-deal__price">
              <b>{$product.price|escape:'html':'UTF-8'}</b>
              <span>{$deal.tax_label|escape:'html':'UTF-8'}{if $deal.unit} / {$deal.unit|escape:'html':'UTF-8'}{/if}</span>
            </p>
            {if $product.has_discount}
              {capture name='m4pDealLowest'}{hook h='displayProductPriceBlock' product=$product type='after_price'}{/capture}
              {if $smarty.capture.m4pDealLowest|trim}<p class="m4p-deal__lowest">{$smarty.capture.m4pDealLowest nofilter}</p>{/if}
            {/if}
          {else}
            <p class="m4p-deal__lock">
              {include file='module:m4p_dealofday/views/templates/hook/_icon.tpl' icon='lock'}
              <a href="{$deal.login_url|escape:'html':'UTF-8'}" rel="nofollow">{l s='Log in to see the price' d='Modules.M4pdealofday.Shop'}</a>
            </p>
          {/if}

          <p class="m4p-deal__plan" data-m4p-deal-closed{if $clock.open} hidden{/if}>
            {if $deal.pool}{l s='Limit %total% %unit%' sprintf=['%total%' => $deal.pool.total, '%unit%' => $deal.pool.unit] d='Modules.M4pdealofday.Shop'} <span aria-hidden="true">|</span> {/if}{$clock.hours|escape:'html':'UTF-8'}
          </p>
          {if $deal.pool}
            <div class="m4p-deal__meter" data-m4p-deal-open{if !$clock.open} hidden{/if}>
              <span class="m4p-deal__bar"><i style="--m4p-deal-fill: {$deal.pool.percent|intval}%"></i></span>
              <small>{l s='ordered %ordered% of %total% %unit%' sprintf=['%ordered%' => $deal.pool.ordered, '%total%' => $deal.pool.total, '%unit%' => $deal.pool.unit] d='Modules.M4pdealofday.Shop'}</small>
            </div>
          {/if}

          {if $deal.can_buy}
            <form class="m4p-deal__form" data-m4p-deal-open{if !$clock.open} hidden{/if} action="{$urls.pages.cart|escape:'html':'UTF-8'}" method="post">
              <input type="hidden" name="id_product" value="{$product.id_product|intval}">
              <input type="hidden" name="token" value="{$static_token|escape:'html':'UTF-8'}">
              <input type="hidden" name="add" value="1">
              {if $deal.theme_qty}
                <div class="quantity-button js-quantity-button">
                  {include file='components/qty-input.tpl' attributes=["id" => "m4p_deal_qty_{$product.id_product}", "value" => "{$product.quantity_wanted}", "min" => "{$product.quantity_required}"]}
                </div>
              {else}
                <span class="m4p-deal__qty" data-m4p-deal-qty>
                  <button type="button" data-step="-1" aria-label="{l s='Less: %name%' sprintf=['%name%' => $product.name] d='Modules.M4pdealofday.Shop'}">{include file='module:m4p_dealofday/views/templates/hook/_icon.tpl' icon='minus'}</button>
                  <input name="qty" type="text" inputmode="numeric" pattern="[0-9]+" value="{$product.quantity_wanted|intval}" min="{$product.quantity_required|intval}"
                    aria-label="{l s='Quantity: %name%' sprintf=['%name%' => $product.name] d='Modules.M4pdealofday.Shop'}">
                  <button type="button" data-step="1" aria-label="{l s='More: %name%' sprintf=['%name%' => $product.name] d='Modules.M4pdealofday.Shop'}">{include file='module:m4p_dealofday/views/templates/hook/_icon.tpl' icon='plus'}</button>
                </span>
              {/if}
              <button class="m4p-deal__add btn btn-primary" type="submit" data-button-action="add-to-cart" data-delay-replay
                aria-label="{l s='Add %name% to cart' sprintf=['%name%' => $product.name] d='Modules.M4pdealofday.Shop'}">
                {include file='module:m4p_dealofday/views/templates/hook/_icon.tpl' icon='shopping-cart'}
                <span>{l s='Add' d='Modules.M4pdealofday.Shop'}</span>
              </button>
            </form>
          {/if}
        </div>
      </article>
    {/if}

    {if $m4pDeal.products}
      <div class="m4p-deal__list" role="list" aria-label="{$m4pDeal.title|escape:'html':'UTF-8'}">
        {foreach from=$m4pDeal.products item=product}
          <div class="m4p-deal__item" role="listitem">
            {include file='catalog/_partials/miniatures/product.tpl' product=$product}
          </div>
        {/foreach}
      </div>
    {/if}
  </div>
</section>
