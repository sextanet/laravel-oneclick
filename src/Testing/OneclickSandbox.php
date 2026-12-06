<?php

namespace SextaNet\LaravelOneclick\Testing;

use Illuminate\Database\Eloquent\Model;
use SextaNet\LaravelOneclick\Models\OneclickCard;
use SextaNet\TransbankSandbox\OneclickSandbox as BaseOneclickSandbox;
use SextaNet\TransbankSandbox\TestCard;

class OneclickSandbox extends BaseOneclickSandbox
{
    public function inscribedCard(Model $owner, ?TestCard $card = null): OneclickCard
    {
        $card ??= $this->approvedCard();
        $username = $owner->getUsernameOneclick();
        $inscription = $this->sandbox->inscribe($username, $card);

        return $owner->storeCardOneclick($username, $inscription['tbk_user'], $inscription['authorization_code'], $card->type(), $card->masked());
    }
}
