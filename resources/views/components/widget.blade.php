@if ($keyId)
<script>window.LivingWeb=window.LivingWeb||{q:[],identify:function(t){this.q.push(['identify',t])},track:function(n,v){this.q.push(['track',n,v])}};</script>
<script async src="{{ $src }}" data-livingweb-key="{{ $keyId }}" data-livingweb-locale="{{ $locale }}"@if ($identity) data-livingweb-identity="{{ $identity }}"@endif></script>
@endif
