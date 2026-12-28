(function () {
 'use strict';
 const settings = window.wc.wcSettings.getSetting('av_crypto_data', {});
 const el = window.wp.element.createElement;
 const {useState,useEffect} = window.wp.element;
 const decode = window.wp.htmlEntities.decodeEntities;
 const coins = Array.isArray(settings.coins) ? settings.coins : [];
 const title = decode(settings.title || 'Cryptocurrency');
 function Content(props) {
  const [coin,setCoin] = useState(coins.length ? coins[0].value : '');
  const subscribe = props.eventRegistration && (props.eventRegistration.onPaymentSetup || props.eventRegistration.onPaymentProcessing);
  const types = props.emitResponse && props.emitResponse.responseTypes;
  useEffect(function () {
   if (!subscribe || !types) return;
   return subscribe(function () {
    if (!coins.some(function(c){return c.value === coin;})) return {type:types.ERROR,message:'Please select an available cryptocurrency.'};
    return {type:types.SUCCESS,meta:{paymentMethodData:{av_crypto_coin:coin}}};
   });
  },[subscribe,types,coin]);
  return el('div',null,el('p',null,decode(settings.description || '')),el('label',{htmlFor:'avcg-block-coin'},'Cryptocurrency'),el('select',{id:'avcg-block-coin',value:coin,onChange:function(e){setCoin(e.target.value);},style:{width:'100%'}},coins.map(function(c){return el('option',{key:c.value,value:c.value},decode(c.label));})));
 }
 window.wc.wcBlocksRegistry.registerPaymentMethod({name:'av_crypto',label:el('span',null,title),content:el(Content),edit:el(Content),canMakePayment:function(){return coins.length>0;},ariaLabel:title,supports:{features:settings.supports || ['products']}});
})();
