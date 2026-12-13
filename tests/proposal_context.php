<?php
declare(strict_types=1);
require __DIR__.'/../src/ProposalContext.php';
if(proposal_brand_hook('EveliaX','ca')!=='Descobreix EveliaX'||proposal_brand_hook('Studio','en')!=='Discover Studio'||proposal_brand_hook('Marca','es')!=='Descubre Marca')throw new RuntimeException('Wrong proposal language');
if(mb_strlen(proposal_brand_hook(str_repeat('a',100),'ca'))>60)throw new RuntimeException('Hook too long');
echo "Localized brand fallback OK\n";
