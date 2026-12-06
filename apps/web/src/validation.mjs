export const STORAGE_KEY = 'ai-mirror.validation.v1';
export function validateTrial(trial) {
 const errors = {};
 for (const key of ['provider','model','category','sample']) if (!String(trial[key] ?? '').trim()) errors[key] = 'Required';
 for (const key of ['seconds','cost']) if (String(trial[key] ?? '').trim() === '' || !Number.isFinite(Number(trial[key])) || Number(trial[key]) < 0) errors[key] = 'Enter a non-negative number';
 for (const key of ['identity','garment']) if (!Number.isInteger(Number(trial[key])) || Number(trial[key]) < 1 || Number(trial[key]) > 5) errors[key] = 'Choose a score from 1 to 5';
 return errors;
}
export function summarize(trials) {
 if (!trials.length) return { count:0, averageSeconds:null, averageCost:null, passRate:null };
 return {count:trials.length,averageSeconds:trials.reduce((s,t)=>s+Number(t.seconds),0)/trials.length,averageCost:trials.reduce((s,t)=>s+Number(t.cost),0)/trials.length,passRate:trials.filter(t=>t.accepted).length/trials.length*100};
}
export function readTrials(storage,key=STORAGE_KEY) {
 try {
 const data=JSON.parse(storage.getItem(key) || '[]');
 return Array.isArray(data) ? data.filter(t=>t && typeof t.id==='string' && Object.keys(validateTrial(t)).length===0 && typeof t.accepted==='boolean') : [];
 } catch { return []; }
}
