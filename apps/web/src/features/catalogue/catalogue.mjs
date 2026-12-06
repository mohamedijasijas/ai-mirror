export const emptyCategory=()=>({name:'',code:'',description:'',status:'active'});
export const emptyVariant=()=>({sku:'',barcode:'',size:'',colour:'',price:'',status:'active'});
export const emptyProduct=()=>({name:'',category_id:'',description:'',brand:'',garment_type:'top',audience:'unisex',status:'draft'});
export const garmentTypes=['top','bottom','dress','saree','outerwear','accessory','other'];
export const audiences=['women','men','unisex','kids'];
export function variantPayload(form,version){return {sku:form.sku.trim().toUpperCase(),barcode:form.barcode?.trim().toUpperCase()||null,size:form.size||null,colour:form.colour||null,price:String(form.price),status:form.status,version};}
export function priceRange(product,currency,locale='en-LK'){
 if(product.price_min===null)return null;
 const format=value=>new Intl.NumberFormat(locale,{style:'currency',currency,minimumFractionDigits:2,maximumFractionDigits:2}).format(Number(value));
 return product.price_min===product.price_max?format(product.price_min):format(product.price_min)+' – '+format(product.price_max);
}

export const garmentNames={top:'Tops',bottom:'Bottoms',dress:'Dresses',saree:'Sarees',outerwear:'Outerwear',accessory:'Accessories',other:'Other'};
export const audienceNames={women:'Women',men:'Men',unisex:'Unisex',kids:'Kids'};
