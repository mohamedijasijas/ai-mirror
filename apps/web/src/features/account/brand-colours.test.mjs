import test from 'node:test';
import assert from 'node:assert/strict';
import {isBrandColour,brandForeground} from './brand-colours.mjs';
test('brand values accept only six hexadecimal digits',()=>{for(const v of ['red','#fff','url(x)','#12345678',null])assert.equal(isBrandColour(v),false);assert.equal(isBrandColour('#214B3A'),true);});
test('black and white brand backgrounds use readable contrasting text',()=>{assert.equal(brandForeground('#000000'),'#FFFFFF');assert.equal(brandForeground('#FFFFFF'),'#000000');});
test('primary palette and malformed preview values have deterministic foregrounds',()=>{assert.equal(brandForeground('#214B3A'),'#FFFFFF');assert.equal(brandForeground('#C9D6B7'),'#000000');assert.equal(brandForeground('invalid'),'#FFFFFF');});
