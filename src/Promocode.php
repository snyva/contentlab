<?php
declare(strict_types=1);
namespace ContentLab;

final class Promocode extends Repository
{
    public function catalog(): array { return $this->query('SELECT * FROM promo_codes ORDER BY created_at DESC')->fetchAll(); }

    public function find(?string $code,?int $existingPromoId=null,bool $lock=false): ?array
    {
        if ($code===null || trim($code)==='') return null;
        if ($lock && !$this->pdo->inTransaction()) throw new \LogicException('Promo lock requires transaction.');
        $promo=$this->query('SELECT *, (valid_from<=NOW() AND valid_until>=NOW()) AS in_period FROM promo_codes WHERE code=?'.($lock?' FOR UPDATE':''),[strtoupper(trim($code))])->fetch();
        if (!$promo) Validator::fail('promo_code','Promo code is invalid or expired.');
        // Existing redemption is retained on reschedule; it does not consume another use.
        $alreadyUsed=$existingPromoId!==null && (int)$promo['id']===$existingPromoId;
        if (!$alreadyUsed && (!(int)$promo['is_active'] || !(int)$promo['in_period'])) Validator::fail('promo_code','Promo code is invalid or expired.');
        if (!$alreadyUsed && $promo['usage_limit']!==null && (int)$promo['usage_count'] >= (int)$promo['usage_limit']) throw new ApiException(409,'Promo code usage limit reached.','promo_code');
        return $promo;
    }

    public function discount(?array $promo,float $subtotal): float
    {
        if (!$promo) return 0.0;
        return $promo['discount_type']==='percent' ? round($subtotal*min((float)$promo['discount_value'],100)/100,2) : min($subtotal,(float)$promo['discount_value']);
    }

    public function redeem(int $promoId,int $bookingId,int $userId,float $discount): void
    {
        if (!$this->pdo->inTransaction()) throw new \LogicException('Redemption requires transaction.');
        // find(..., lock:true) locks the promo beforehand. This predicate is an extra safeguard.
        $update=$this->query('UPDATE promo_codes SET usage_count=usage_count+1 WHERE id=? AND is_active=1 AND valid_from<=NOW() AND valid_until>=NOW() AND (usage_limit IS NULL OR usage_count<usage_limit)',[$promoId]);
        if ($update->rowCount()!==1) throw new ApiException(409,'Promo code is no longer available.','promo_code');
        $this->query('INSERT INTO promo_redemptions(promo_id,booking_id,user_id,discount_amount) VALUES(?,?,?,?)',[$promoId,$bookingId,$userId,$discount]);
    }

    public function code(int $id): ?string
    {
        $code=$this->query('SELECT code FROM promo_codes WHERE id=?',[$id])->fetchColumn();
        return $code===false?null:(string)$code;
    }

    public function create(array $data): array
    {
        $code=strtoupper(Validator::text($data['code']??'','code',3,40));
        if (!preg_match('/^[A-Z0-9_-]+$/D',$code)) Validator::fail('code','Invalid promo code.');
        $type=Validator::choice($data['discount_type']??'','discount_type',['percent','fixed']);
        $value=Validator::number($data['discount_value']??null,'discount_value',0.01,$type==='percent'?100:99999999.99);
        $from=Validator::dateTime($data['valid_from']??'','valid_from');
        $until=Validator::dateTime($data['valid_until']??'','valid_until');
        if ($until<=$from) Validator::fail('valid_until','Promo end must follow start.');
        $limit=($data['usage_limit']??'')===''?null:Validator::int($data['usage_limit'],'usage_limit',1,4294967295);
        $this->query('INSERT INTO promo_codes(code,discount_type,discount_value,valid_from,valid_until,usage_limit) VALUES(?,?,?,?,?,?)',[$code,$type,$value,$from->format('Y-m-d H:i:s'),$until->format('Y-m-d H:i:s'),$limit]);
        return ['message'=>'Promo code created.'];
    }

    public function toggle(array $data): array
    {
        $this->query('UPDATE promo_codes SET is_active=IF(is_active=1,0,1) WHERE id=?',[Validator::int($data['id']??null,'id')]);
        return ['message'=>'Promo code status updated.'];
    }
}
