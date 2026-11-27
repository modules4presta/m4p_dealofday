{**
 * m4p_dealofday
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
{strip}
{if $m4pDeal.theme_icons}
  {include file='_partials/icon.tpl' icon=$icon icon_size=16}
{else}
  <svg class="m4p-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    {if $icon == 'arrow-right'}<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>
    {elseif $icon == 'clock'}<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>
    {elseif $icon == 'lock'}<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
    {elseif $icon == 'minus'}<path d="M5 12h14"/>
    {elseif $icon == 'plus'}<path d="M5 12h14"/><path d="M12 5v14"/>
    {elseif $icon == 'shopping-cart'}<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>{/if}
  </svg>
{/if}
{/strip}
