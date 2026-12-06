<?php
namespace App\Support;
use Illuminate\Validation\ValidationException;
final class CatalogueCsv
{
    public const HEADERS=[
        'categories'=>['csv_encoding','category_id','category_version','name','code','description','status'],
        'products'=>['csv_encoding','product_id','product_version','product_key','product_name','category_code','brand','description','garment_type','audience','product_status','variant_id','sku','barcode','size','colour','price','variant_status','currency'],
    ];
    private const IDENTIFIERS=['category_id','product_id','variant_id','product_key','code','category_code','sku','barcode'];
    private static function fail(string $message): never {throw ValidationException::withMessages(['file'=>__($message)]);}
    public static function parse(string $bytes,string $kind): array
    {
        if(str_starts_with($bytes,"\xef\xbb\xbf"))$bytes=substr($bytes,3);
        if(!mb_check_encoding($bytes,'UTF-8')||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$bytes))self::fail('Use a UTF-8 CSV file with comma-separated columns.');
        // Strict CSV state machine: bare quotes, trailing junk and unterminated cells are errors.
        $records=[];$cells=[];$cell='';$state=0;$length=strlen($bytes);
        for($i=0;$i<$length;$i++){
            $ch=$bytes[$i];
            if($state===2){if($ch==='"'){if(($bytes[$i+1]??'')==='"'){$cell.='"';$i++;}else $state=3;}else $cell.=$ch;}
            elseif($ch===','||$ch==="\n"||$ch==="\r"){
                $cells[]=$cell;$cell='';$state=0;
                if($ch!==','){if($ch==="\r"&&($bytes[$i+1]??'')==="\n")$i++;$records[]=$cells;$cells=[];if(count($records)>1001)self::fail('Import at most 500 data rows at a time.');}
            }
            elseif($ch==='"'){if($state!==0)self::fail('CSV quotes are malformed. Use the downloaded template.');$state=2;}
            else{if($state===3)self::fail('CSV quotes are malformed. Use the downloaded template.');$cell.=$ch;$state=1;}
            if(strlen($cell)>16000)self::fail('A CSV cell is too long.');
        }
        if($state===2)self::fail('CSV quotes are malformed. Use the downloaded template.');
        if($cell!==''||count($cells)>0||$state!==0){$cells[]=$cell;$records[]=$cells;}
        $header=array_shift($records)??[];$expected=self::HEADERS[$kind];
        if(count($header)!==count($expected)||count(array_unique($header))!==count($header)||array_diff($header,$expected)||array_diff($expected,$header))self::fail('CSV headers do not match this import type. Download a fresh template.');
        $result=[];
        foreach($records as $index=>$values){
            if(count($values)===1&&$values[0]==='')continue;
            if(count($values)!==count($header))self::fail('A CSV row has the wrong number of columns.');
            $row=array_combine($header,$values);$encoding=$row['csv_encoding'];
            if(!in_array($encoding,['plain','mirror-safe-v1'],true))self::fail('The CSV encoding marker is invalid. Keep the template marker.');
            foreach($row as $key=>$value)if($encoding==='mirror-safe-v1')$row[$key]=self::unshield($key,$value);
            $result[]=['row'=>$index+2,'data'=>$row];
            if(count($result)>500)self::fail('Import at most 500 data rows at a time.');
        }
        if(!$result)self::fail('The CSV has no data rows.');return $result;
    }
    private static function dangerous(string $value): bool {return (bool)preg_match('/^[\s\p{Z}\x{FEFF}]*[=+\-@]/u',$value);}
    public static function shield(string $key,string $value): string
    {
        if($value!==''&&(in_array($key,self::IDENTIFIERS,true)||str_starts_with($value,"'")||self::dangerous($value)))return "'".$value;return $value;
    }
    private static function unshield(string $key,string $value): string
    {
        if(!str_starts_with($value,"'"))return $value;$rest=substr($value,1);
        return in_array($key,self::IDENTIFIERS,true)||str_starts_with($rest,"'")||self::dangerous($rest)?$rest:$value;
    }
    public static function encode(string $kind,array $rows): string
    {
        $f=fopen('php://temp','r+');fwrite($f,"\xef\xbb\xbf");fputcsv($f,self::HEADERS[$kind],',','"','',"\r\n");
        foreach($rows as $row){$row['csv_encoding']='mirror-safe-v1';$values=[];foreach(self::HEADERS[$kind] as $key)$values[]=self::shield($key,(string)($row[$key]??''));fputcsv($f,$values,',','"','',"\r\n");}
        rewind($f);$bytes=stream_get_contents($f);fclose($f);return $bytes;
    }
}
