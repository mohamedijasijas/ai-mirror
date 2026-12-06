export const stateLabels={active:'Active',trialing:'Trial',paused:'Paused',cancelled:'Cancelled',expired:'Expired',scheduled:'Scheduled',setup_required:'Setup required'};
export function usagePercent(used,limit){if(!Number.isFinite(used)||!Number.isFinite(limit)||limit<=0)return used>0?100:0;return Math.max(0,Math.min(100,used/limit*100));}
export function usageLabel(resource){return resource.used>resource.limit?'Over limit':resource.used===resource.limit?'At limit':'Available capacity';}
export function periodLabel(assignment){return assignment?.ends_at?'Period ends':assignment?.plan_code==='development'?'No expiry in development':'Period not configured';}
