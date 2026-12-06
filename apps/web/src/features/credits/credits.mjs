export const creditKinds={grant:'Credit addition',revoke:'Credit removal',reserve:'Reserve credits',start:'Processing started',capture:'Charge credits',release:'Release credits',expire:'Expired hold released',refund:'Refund credits'};
export const creditStates={reserved:'Held',processing:'Processing',captured:'Charged',released:'Released',expired:'Expired',refunded:'Refunded'};
export function signedCredits(value,locale='en-LK'){if(!Number.isSafeInteger(value))return '—';return (value>0?'+':'')+new Intl.NumberFormat(locale,{maximumFractionDigits:0}).format(value);}
export function reservationLabel(row){return row.awaiting_expiry?'Awaiting expiry release':creditStates[row.status]||'Unknown state';}
export function walletAmounts(wallet){const available=wallet?.available,reserved=wallet?.reserved;return Number.isSafeInteger(available)&&Number.isSafeInteger(reserved)&&available>=0&&reserved>=0?{available,reserved,total:available+reserved}:null;}
