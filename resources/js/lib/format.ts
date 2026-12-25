export const money = (v:number) => `Tk ${v.toLocaleString('en-US',{minimumFractionDigits:0,maximumFractionDigits:2})}`;
export const dateTime = (iso:string) => new Date(iso).toLocaleString('en-GB',{day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit'});
