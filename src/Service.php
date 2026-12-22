<?php
declare(strict_types=1);
namespace ContentLab;

final class Service extends Repository
{
    public function catalog(bool $admin=false): array
    {
        return $this->query($admin?'SELECT * FROM services ORDER BY id':'SELECT id,name,description,price FROM services WHERE is_active=1 ORDER BY id')->fetchAll();
    }
    public function selected(array $ids): array
    {
        if (!$ids) return [];
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $rows=$this->query("SELECT id,name,price FROM services WHERE is_active=1 AND id IN ($marks) ORDER BY id",$ids)->fetchAll();
        if (count($rows)!==count($ids)) Validator::fail('service_ids','One or more selected services are unavailable.');
        return $rows;
    }
    public function bookingItems(int $id): array
    {
        return $this->query('SELECT s.id,s.name,bs.quantity,bs.unit_price FROM booking_services bs JOIN services s ON s.id=bs.service_id WHERE bs.booking_id=?',[$id])->fetchAll();
    }
    public function save(array $data): array
    {
        $id=Validator::int($data['id']??0,'id',0);
        $values=[Validator::text($data['name']??'','name',1,120),Validator::text($data['description']??'','description',0,255),Validator::number($data['price']??0,'price'),!empty($data['is_active'])?1:0];
        if ($id>0) $this->query('UPDATE services SET name=?,description=?,price=?,is_active=? WHERE id=?',[...$values,$id]);
        else $this->query('INSERT INTO services(name,description,price,is_active) VALUES(?,?,?,?)',$values);
        return ['message'=>'Service saved.'];
    }
}
