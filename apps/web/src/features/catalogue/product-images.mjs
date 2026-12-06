export const imagePurposes=['gallery','ai_reference'];
export const imageViews=['front','back','side','detail','other'];
export function imageFileError(file){if(!file)return 'Choose an image first.';if(!['image/jpeg','image/png','image/webp'].includes(file.type))return 'Choose a JPG, PNG or WebP image.';if(file.size>5*1024*1024)return 'Upload images up to 5 MB.';return null;}
export function moveImage(ids,id,direction){const result=[...ids];const index=result.indexOf(id),target=index+direction;if(index<0||target<0||target>=result.length)return result;[result[index],result[target]]=[result[target],result[index]];return result;}
export function imageMetadata(image,version){const data={version,variant_id:image.variant_id||null,alt_text:image.alt_text||null,view_angle:image.view_angle,make_cover:!!image.is_cover};if(image.purpose==='ai_reference'){data.review_status=image.review_status;data.review_note=image.review_note||null;}return data;}
