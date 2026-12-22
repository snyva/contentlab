<?php
declare(strict_types=1);
require __DIR__.'/../src/autoload.php';
use ContentLab\{Validator,ApiException};
function expect(bool $condition,string $message): void { if(!$condition) throw new RuntimeException($message); }
function invalid(callable $fn): void { try{$fn();}catch(ApiException $e){expect($e->status===400,'wrong status');return;}throw new RuntimeException('Invalid input accepted'); }
expect(Validator::phone('+79991234567')==='+79991234567','phone');
expect(Validator::email('test@example.net')==='test@example.net','email');
expect(Validator::dateTime('2030-02-28T10:30')->format('Y-m-d H:i:s')==='2030-02-28 10:30:00','datetime');
expect(Validator::time('09:00','open_time')==='09:00:00','time');
expect(Validator::serviceIds([1,'2',1])===[1,2],'services');
invalid(fn()=>Validator::phone('89991234567'));
invalid(fn()=>Validator::email('abc'));
invalid(fn()=>Validator::date('2030-02-30'));
invalid(fn()=>Validator::dateTime('tomorrow'));
invalid(fn()=>Validator::dateTime('2030-01-01T25:00'));
invalid(fn()=>Validator::int(0,'duration',1,12));
invalid(fn()=>Validator::int(1.5,'duration',1,12));
invalid(fn()=>Validator::photos([]));
invalid(fn()=>Validator::imageUrl('javascript:alert(1)','photo_url'));
echo "Validator: all 14 checks passed.\n";
