<?php
return [
 // Development access is effective ONLY in local/testing environments.
 'default_plan'=>env('MIRROR_DEFAULT_PLAN','development'),
 'trial_days'=>14,
 'catalog'=>[
  'development'=>['name'=>'Development access','limits'=>['branches'=>100,'products'=>10000,'staff_seats'=>100],'features'=>['bulk_import'=>true,'bulk_export'=>true,'inventory_changes'=>true,'ai_reference_uploads'=>true]],
  'starter'=>['name'=>'Starter','limits'=>['branches'=>1,'products'=>250,'staff_seats'=>3],'features'=>['bulk_import'=>false,'bulk_export'=>false,'inventory_changes'=>false,'ai_reference_uploads'=>false]],
  'growth'=>['name'=>'Growth','limits'=>['branches'=>5,'products'=>2500,'staff_seats'=>15],'features'=>['bulk_import'=>true,'bulk_export'=>true,'inventory_changes'=>true,'ai_reference_uploads'=>true]],
  'scale'=>['name'=>'Scale','limits'=>['branches'=>25,'products'=>25000,'staff_seats'=>100],'features'=>['bulk_import'=>true,'bulk_export'=>true,'inventory_changes'=>true,'ai_reference_uploads'=>true]],
 ],
];
