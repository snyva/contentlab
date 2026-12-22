<?php
declare(strict_types=1);
namespace ContentLab;

final class Catalog extends Repository
{
    public function get(bool $admin=false): array
    {
        $result=[
            'rooms'=>(new Hall($this->pdo))->catalog($admin),
            'services'=>(new Service($this->pdo))->catalog($admin),
            'reviews'=>(new Review($this->pdo))->catalog($admin)
        ];
        if($admin) $result['promos']=(new Promocode($this->pdo))->catalog();
        return $result;
    }

    public function save(array $data): array
    {
        return match(Validator::choice($data['action']??'','action',['review_moderation','room','service','promo','promo_toggle','schedule'])){
            'review_moderation'=>(new Review($this->pdo))->moderate($data),
            'room'=>(new Hall($this->pdo))->save($data),
            'service'=>(new Service($this->pdo))->save($data),
            'promo'=>(new Promocode($this->pdo))->create($data),
            'promo_toggle'=>(new Promocode($this->pdo))->toggle($data),
            'schedule'=>(new Hall($this->pdo))->saveSchedule($data)
        };
    }
}
