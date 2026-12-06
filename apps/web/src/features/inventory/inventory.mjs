export const stockLabels={in_stock:'In stock',low_stock:'Low stock',out_of_stock:'Out of stock',untracked:'Untracked',unavailable:'Unavailable'};
export const operationLabels={set:'Set counted quantity',increase:'Add stock',decrease:'Remove stock',threshold:'Change low-stock threshold'};
export function wholeUnits(value){const s=String(value??'');return /^\d{1,7}$/.test(s)&&Number(s)<=1000000?Number(s):null;}
export function stockPreview(item,form){
 const amount=form.operation==='threshold'?0:wholeUnits(form.quantity),threshold=['set','threshold'].includes(form.operation)?wholeUnits(form.low_stock_threshold):item.low_stock_threshold;
 if(amount===null||threshold===null)return {error:'Use whole units from 0 to 1000000.'};
 if(!item.tracked&&form.operation!=='set')return {error:'Set the initial stock count before making adjustments.'};
 if(['increase','decrease'].includes(form.operation)&&amount===0)return {error:'Stock adjustments must be at least one unit.'};
 const before=item.quantity??0,after=({set:amount,increase:before+amount,decrease:before-amount,threshold:before})[form.operation];
 if(after===undefined||after<0||after>1000000)return {error:'The resulting stock must be between 0 and 1000000.'};
 return {before:item.quantity,after,threshold,delta:after-before};
}
export function adjustmentBody(item,form,requestId){const result=stockPreview(item,form);if(result.error)throw Error(result.error);return {request_id:requestId,version:item.version,operation:form.operation,reason:form.reason.trim(),...(form.operation!=='threshold'?{quantity:wholeUnits(form.quantity)}:{}),...(['set','threshold'].includes(form.operation)?{low_stock_threshold:result.threshold}:{})};}
export function newStockForm(item){return {operation:'set',quantity:item.quantity===null?'':String(item.quantity),low_stock_threshold:String(item.low_stock_threshold??0),reason:''};}
