// An original, full-body stylized character. No external models or runtime downloads.
import {clamp,poseDirection,temporalAlpha} from './avatar-live-core.mjs?v=24';
import {handDirection,palmBasis} from './avatar-live-hands.mjs?v=18';
import {secondaryMotion} from './avatar-live-secondary.mjs?v=1';

export function buildStylizedCharacter(T,variant='cartoon'){
 const group=new T.Group(),pelvis=new T.Group(),torso=new T.Group(),head=new T.Group();
 group.add(pelvis);pelvis.add(torso);head.position.set(0,.48,0);torso.add(head);
 const mat=(color,roughness=.72)=>new T.MeshStandardMaterial({color,roughness});
 const ogre=variant==='ogre',dog=variant==='dog',woman=variant==='studio-woman',man=variant==='studio-man',studio=woman||man;
 const skin=mat(ogre?0x718a45:dog?0xb48455:woman?0xe5ac8b:man?0xd4a17d:0xc8916f),skinLight=mat(ogre?0x9cad65:dog?0xd4ad79:woman?0xe9b495:man?0xdbaa87:0xd69f80),lipColor=mat(ogre?0x526635:dog?0x69402c:0xa65252),hair=mat(ogre?0x526635:dog?0x69402c:woman?0x513129:man?0x30251e:0x302320),suit=mat(ogre?0x795b36:dog?0x355f62:woman?0x708d79:man?0x527a9a:0x263e50),lapel=mat(0x3c596a),shirt=mat(0xece7db),pants=mat(0x243441),shoe=mat(0x20282a),mouthDark=mat(0x3c1620),tongueMat=mat(0xd86e75),teethMat=mat(0xfff4df,.38),eyeWhite=mat(0xfff7e7,.42),iris=mat(0x705238,.35),pupil=mat(0x1b1716,.25);
 const ball=new T.SphereGeometry(1,48,32),ring=new T.TorusGeometry(1,.105,12,56);
 function oval(parent,material,pos,size){const m=new T.Mesh(ball,material);m.position.set(...pos);m.scale.set(...size);parent.add(m);return m;}
 function node(parent,pos){const n=new T.Group();n.position.set(...pos);parent.add(n);return n;}
 function cylinder(parent,material,top,bottom,length,pos){const m=new T.Mesh(new T.CylinderGeometry(top,bottom,length,24),material);m.position.set(...pos);parent.add(m);return m;}
 // Secondary attachments retain their authored rest orientation.
 const hairJoints=[],earJoints=[],clothJoints=[];let secondary=null;
 function attachment(parent,pos,restZ,collection,weight=1){const pivot=node(parent,pos);pivot.rotation.z=restZ;collection.push({pivot,restZ,weight});return pivot;}
 // Clothes have coherent seams, lapels, neck opening, and restrained proportions.
 const chest=oval(torso,suit,[0,.02,0],[woman?.315:.35,.43,.20]);const chestRest=chest.scale.clone();
 if(studio){oval(torso,shirt,[0,.29,.145],[.125,.10,.060]);const neckTrim=oval(torso,suit,[0,.25,.19],[.138,.055,.034]);neckTrim.rotation.x=.25;}
 else{oval(torso,shirt,[0,.08,.173],[.17,.35,.065]);for(const side of [-1,1]){const pivot=attachment(torso,[side*.139,.29,.195],side*-.24,clothJoints,side);oval(pivot,lapel,[0,-.15,0],[.075,.23,.034]);}}
 oval(torso,pants,[0,-.35,0],[.29,.21,.18]);
 cylinder(torso,skin,.105,.115,.20,[0,.39,0]);
 oval(head,skinLight,[0,.18,0],[woman?.266:.28,.335,.245]);
 if(studio){oval(head,skinLight,[0,.015,.013],[woman?.207:.225,.175,.21]);}else oval(head,skin,[0,-.008,.018],[.218,.18,.208]);
 // A compact stylized haircut and small ears (not oversized spheres).
 if(woman){
  // Rounded bob with side part, sculpted locks and clear face silhouette.
  oval(head,hair,[0,.25,-.092],[.292,.337,.215]);
  for(const s of [-1,1]){const pivot=attachment(head,[s*.235,.34,-.035],s*.09,hairJoints,1);oval(pivot,hair,[0,-.197,0],[.083,.252,.132]);}
  oval(head,hair,[0,.36,-.03],[.288,.191,.240]);
  const fringe=attachment(head,[-.106,.394,.153],.36,hairJoints,.38);oval(fringe,hair,[0,0,0],[.169,.083,.101]);
  const strand=attachment(head,[.145,.407,.115],-.48,hairJoints,.42);oval(strand,hair,[0,0,0],[.117,.076,.114]);
 }else if(man){
  oval(head,hair,[0,.34,-.065],[.283,.204,.221]);
  for(const s of [-1,1])oval(head,hair,[s*.242,.25,-.042],[.045,.123,.114]);
  const quiff=attachment(head,[-.052,.423,.088],-.18,hairJoints,.18);oval(quiff,hair,[0,0,0],[.209,.094,.155]);
  const part=oval(head,hair,[.14,.383,.121],[.112,.064,.106]);part.rotation.z=.4;
 }else if(!ogre&&!dog){oval(head,hair,[0,.33,-.038],[.288,.237,.239]);const sweep=attachment(head,[-.08,.396,.125],-.2,hairJoints,.25);oval(sweep,hair,[0,0,0],[.203,.107,.144]);}
 for(const s of [-1,1]){
  if(ogre){const ear=attachment(head,[s*.275,.20,-.015],s*.48,earJoints,s*.35);oval(ear,skin,[s*.05,0,0],[.12,.055,.06]);oval(ear,skinLight,[s*.135,0,.015],[.045,.042,.04]);}
  else if(dog){const ear=attachment(head,[s*.27,.35,-.03],-s*.18,earJoints,s);oval(ear,hair,[0,-.14,0],[.085,.23,.09]);oval(ear,skin,[0,-.13,.052],[.048,.15,.035]);}
  else{const ear=attachment(head,[s*.273,.155,-.008],0,earJoints,s*.035);oval(ear,skin,[0,0,0],[.057,.092,.057]);oval(ear,skinLight,[s*.012,0,.035],[.031,.063,.020]);oval(ear,lipColor,[s*.011,.004,.046],[.015,.037,.009]);oval(ear,skin,[0,-.065,.017],[.026,.028,.025]);}
 }
 const eyes=[],brows=[],gazes=[],cheeks=[],lids=[];
 for(const side of [-1,1]){
  const eye=node(head,[side*.112,.205,.211]);
  oval(eye,eyeWhite,[0,0,0],[.083,.054,.044]);
  // The iris and pupil rotate together about the eyeball centre, not across a flat plane.
  const gaze=node(eye,[0,0,0]),irisSurface=node(gaze,[0,0,.040]);
  oval(irisSurface,iris,[0,0,0],[.032,.034,.009]);
  oval(irisSurface,pupil,[0,0,.008],[.015,.018,.004]);
  oval(irisSurface,eyeWhite,[-.009,.011,.013],[.004,.005,.002]);
  eyes.push(eye);gazes.push(gaze);
  const upperLid=oval(eye,skinLight,[0,.043,.018],[.082,.014,.042]);
  const lowerLid=oval(eye,skinLight,[0,-.045,.017],[.081,.011,.041]);
  lids.push({upperLid,lowerLid});
  brows.push(oval(head,hair,[side*.113,.286,.203],[.079,woman?.010:.014,.025]));
  cheeks.push(oval(head,skinLight,[side*.167,.094,studio?.176:.185],[.075,.065,studio?.033:.044]));
 }
 let nose,noseBase;
 if(dog){oval(head,skinLight,[0,.078,.225],[.145,.073,.098]);nose=oval(head,pupil,[0,.127,.308],[.059,.04,.038]);}
 else{nose=oval(head,skinLight,[0,.126,.238],[ogre?.075:.053,.066,.059]);noseBase=oval(head,skin,[0,.09,.257],[ogre?.085:.06,.026,.036]);}
 const noseRest=nose.scale.clone(),noseY=nose.position.y,noseBaseRest=noseBase?.scale.clone();
 // Explicit oral geometry: dark opening, lip rim, upper/lower teeth and tongue.
 const mouth=node(head,[0,.006,dog?.30:.229]);
 const cavity=oval(mouth,mouthDark,[0,0,0],[.108,.007,.025]);
 const rim=new T.Mesh(ring,lipColor);rim.position.z=.016;mouth.add(rim);
 const upperTeeth=oval(mouth,teethMat,[0,0,.019],[.076,.012,.012]);
 const lowerTeeth=oval(mouth,teethMat,[0,0,.019],[.063,.008,.010]);
 const tongueRoot=node(mouth,[0,0,.022]);
 const tongue=oval(tongueRoot,tongueMat,[0,0,0],[.061,.014,.012]);
 const tongueTip=node(tongueRoot,[0,0,.015]);
 oval(tongueTip,tongueMat,[0,0,.012],[.041,.010,.023]);
 const jaw=oval(head,studio?skinLight:skin,[0,-.085,.06],[studio?.164:.173,.10,.15]);

 const limbs=[],hands=[],shoulders=[],feet=[];
 for(const [side,s,a,b,c] of [['left',1,11,13,15],['right',-1,12,14,16]]){
  const shoulder=node(torso,[s*.292,.238,0]),elbow=node(shoulder,[0,-.32,0]),wrist=node(elbow,[0,-.285,0]);
  shoulders.push({side,node:shoulder,restY:shoulder.position.y});
  oval(shoulder,suit,[0,0,0],[.107,.11,.105]);cylinder(shoulder,suit,.101,.078,.32,[0,-.16,0]);
  oval(elbow,suit,[0,0,0],[.079,.079,.077]);cylinder(elbow,suit,.078,.061,.245,[0,-.12,0]);
  cylinder(elbow,shirt,.062,.060,.045,[0,-.263,0]);
  oval(wrist,skin,[0,-.066,0],[.063,.078,.035]);
  oval(wrist,skinLight,[s*.031,-.052,.018],[.032,.049,.021]);
  oval(wrist,skin,[s*-.026,-.074,.016],[.028,.051,.021]);
  const fingers=[];
  for(let f=0;f<5;f++){
   const thumb=f===0,offset=s*(.054-f*.026),first=node(wrist,[offset,thumb?-.052:-.132,thumb?.012:0]);let parent=first;
   const lengths=thumb?[.042,.03,.024]:[[0,0,0],[.049,.032,.024],[.056,.036,.027],[.052,.034,.025],[.039,.026,.020]][f];
   for(let j=0;j<3;j++){
    const len=lengths[j],r=.014-j*.002;
    oval(parent,skin,[0,-len*.44,0],[r,len*.60,r*.9]);
    if(j===0)oval(parent,skin,[0,0,0],[r*1.04,r*.93,r*.9]);
    if(j===2&&!dog&&!ogre)oval(parent,skinLight,[0,-len*.62,-r*.77],[r*.67,len*.30,r*.22]);
    fingers.push({joint:parent,a:1+4*f+j,b:2+4*f+j,rest:thumb&&j===0?[s*.65,-.76,.05]:[0,-1,0]});
    if(j<2)parent=node(parent,[0,-len,0]);
   }
  }
  limbs.push({node:shoulder,a,b,rest:[s*.17,-.98,0]},{node:elbow,a:b,b:c,rest:[s*.08,-.97,.18]});
  // Bind the palm frame to the actual authored hand. A constant 180-degree
  // correction gives the wrong twist on one side and at some wrist angles.
  const forward=new T.Vector3(0,-1,0),across=new T.Vector3(s,0,0),normal=new T.Vector3().crossVectors(across,forward).normalize(),right=new T.Vector3().crossVectors(forward,normal).normalize();
  const localBasis=new T.Quaternion().setFromRotationMatrix(new T.Matrix4().makeBasis(right,forward,normal));
  hands.push({side,wrist,fingers,localBasis});
 }
 for(const [s,a,b,c] of [[1,23,25,27],[-1,24,26,28]]){
  const hip=node(pelvis,[s*.142,-.42,0]),knee=node(hip,[0,-.36,0]),foot=node(knee,[0,-.35,0]);feet.push({side:s===1?'left':'right',foot});
  cylinder(hip,pants,.122,.098,.36,[0,-.18,0]);oval(knee,pants,[0,0,0],[.10,.10,.10]);cylinder(knee,pants,.096,.073,.35,[0,-.175,0]);oval(foot,shoe,[0,-.036,.073],[.091,.066,.157]);
  limbs.push({node:hip,a,b,rest:[0,-1,0]},{node:knee,a:b,b:c,rest:[0,-1,0]});
 }
 const down=new T.Vector3(0,-1,0),identity=new T.Quaternion(),tmp=new T.Quaternion();
 function aim(joint,dir,alpha){
  joint.parent.getWorldQuaternion(tmp).invert();
  const target=new T.Vector3(...dir).applyQuaternion(tmp).normalize();
  joint.quaternion.slerp(new T.Quaternion().setFromUnitVectors(down,target),alpha);
  joint.updateWorldMatrix(true,true);
 }
 function apply(v,p,dt=0){
  const alpha=dt?temporalAlpha(dt,.085):1,get=k=>clamp(v[k]??0);
  pelvis.rotation.set(0,p.pelvis?.yaw??0,p.pelvis?.roll??0);
  torso.rotation.set(p.torso?.pitch??0,(p.torso?.yaw??0)-(p.pelvis?.yaw??0),(p.torso?.roll??0)-(p.pelvis?.roll??0));
  for(const s of shoulders)s.node.position.y=s.restY+clamp(p.shoulders?.[s.side]??0,-.24,.32)*.27;
  group.updateMatrixWorld(true);head.quaternion.copy(torso.getWorldQuaternion(new T.Quaternion()).invert().multiply(new T.Quaternion().setFromEuler(new T.Euler(p.pitch??0,-(p.yaw??0),-(p.roll??0)))));
  secondary=secondaryMotion(secondary,p,dt);
  for(const {pivot,restZ,weight} of hairJoints){pivot.rotation.x=secondary.hairX.x*weight;pivot.rotation.z=restZ+secondary.hairZ.x*weight;}
  for(const {pivot,restZ,weight} of earJoints)pivot.rotation.z=restZ+secondary.ear.x*weight;
  for(const {pivot,restZ,weight} of clothJoints)pivot.rotation.z=restZ+secondary.cloth.x*weight;
  // Subtle synthetic breathing, not a measured respiratory signal.
  const breath=Math.sin(secondary.time*2*Math.PI/4.5)*.006;
  chest.scale.copy(chestRest);chest.scale.z*=1+breath;
  const open=get('jawopen')*(1-get('mouthclose')*.95),smile=(get('mouthsmileleft')+get('mouthsmileright'))/2,round=Math.max(get('mouthpucker'),get('mouthfunnel')),frown=(get('mouthfrownleft')+get('mouthfrownright'))/2;
  const spread=(get('mouthstretchleft')+get('mouthstretchright'))*.5,press=(get('mouthpressleft')+get('mouthpressright'))*.5;
  const upper=(get('mouthupperupleft')+get('mouthupperupright'))*.5,lower=(get('mouthlowerdownleft')+get('mouthlowerdownright'))*.5,roll=(get('mouthrollupper')+get('mouthrolllower'))*.5;
  const w=Math.max(.032,.105*(1+.36*smile+.32*spread-.67*round)),h=Math.max(.003,(.005+open*.092+round*.015+(upper+lower)*.018)*(1-press*.48)*(1-get('mouthclose')*.8));
  jaw.position.y=-.085-open*.055;jaw.position.x=(get('jawleft')-get('jawright'))*.028;jaw.position.z=.06+get('jawforward')*.025;mouth.position.x=jaw.position.x*.5+(get('mouthleft')-get('mouthright'))*.035;mouth.position.y=.006-open*.024+smile*.014-frown*.01+(upper-lower)*.014;mouth.position.z=(dog?.30:.229)+round*.015-roll*.008;
  cavity.scale.set(w,h,.025);rim.scale.set(w*.99,h,.014);rim.rotation.z=(get('mouthsmileleft')-get('mouthsmileright')+get('mouthupperupleft')-get('mouthupperupright')-get('mouthlowerdownleft')+get('mouthlowerdownright'))*.15;
  upperTeeth.visible=open>.12;upperTeeth.scale.set(w*.69,Math.min(.014,h*.3),.012);upperTeeth.position.y=h*.60;
  lowerTeeth.visible=open>.42;lowerTeeth.scale.set(w*.62,Math.min(.008,h*.15),.009);lowerTeeth.position.y=-h*.73;
  const extend=get('tongueout'),tongueSide=get('tongueright')-get('tongueleft'),tongueLift=get('tongueup')-get('tonguedown');
  tongueRoot.visible=open>.24||extend>.2;
  tongueRoot.position.set(tongueSide*.025,-h*.43-extend*.018,.021+extend*.045);
  tongueRoot.rotation.set(-tongueLift*.35,tongueSide*.40,0);
  tongue.scale.set(w*.58,Math.max(.007,h*.24+extend*.012),.013+extend*.019);
  tongueTip.position.z=.006+extend*.030;
  tongueTip.rotation.x=-tongueLift*.65;
  const sneer=(get('nosesneerleft')+get('nosesneerright'))*.5,puff=get('cheekpuff');
  nose.scale.copy(noseRest);nose.scale.x*=1+sneer*.22;nose.position.y=noseY+sneer*.019;
  if(noseBase){noseBase.scale.copy(noseBaseRest);noseBase.scale.x*=1+sneer*.23;}
  for(let i=0;i<2;i++){
   const side=i===0?'right':'left',s=i===0?-1:1,blink=get('eyeblink'+side),wide=get('eyewide'+side),squint=get('eyesquint'+side),up=get('browinnerup'),outer=get('browouterup'+side),downB=get('browdown'+side);
   eyes[i].scale.y=Math.max(.045,(1-blink*.96)*(1+wide*.38-squint*.35-get('cheeksquint'+side)*.18));
   gazes[i].rotation.y=(get('eyelookout'+side)-get('eyelookin'+side))*s*.48;
   gazes[i].rotation.x=-(get('eyelookup'+side)-get('eyelookdown'+side))*.40;
   lids[i].upperLid.position.y=.043-blink*.025-wide*.006+squint*-.006;
   lids[i].lowerLid.position.y=-.045+blink*.012+squint*.009;
   brows[i].position.y=.286+up*.038+outer*.034-downB*.028;brows[i].rotation.z=s*(-.1+downB*.38-up*.26);
   cheeks[i].position.y=.094+get('cheeksquint'+side)*.016+get('nosesneer'+side)*.01;cheeks[i].scale.set(.075*(1+puff*.23),.065*(1+puff*.25),(studio?.033:.044)*(1+puff*.65));
  }
  group.updateMatrixWorld(true);
  for(const l of limbs)aim(l.node,poseDirection(p.body,l.a,l.b)??l.rest,alpha);
  for(const f of feet){const a=p.feet?.[f.side];const goal=a?.observed?f.foot.parent.getWorldQuaternion(new T.Quaternion()).invert().multiply(new T.Quaternion().setFromEuler(new T.Euler(a.pitch??0,a.yaw??0,0))):identity;f.foot.quaternion.slerp(goal,alpha);f.foot.updateWorldMatrix(true,true);}
  for(const h of hands){
   const points=p.hands?.[h.side],basis=palmBasis(points);
   let goal=identity;
   if(basis){const world=new T.Quaternion().setFromRotationMatrix(new T.Matrix4().makeBasis(...basis.map(x=>new T.Vector3(...x))));world.multiply(h.localBasis.clone().invert());h.wrist.parent.getWorldQuaternion(tmp).invert();goal=tmp.clone().multiply(world);}
   h.wrist.quaternion.slerp(goal,alpha);h.wrist.updateWorldMatrix(true,true);
   for(const f of h.fingers){
    const direction=handDirection(points,f.a,f.b);
    if(direction)aim(f.joint,direction,alpha);
    else {f.joint.quaternion.slerp(new T.Quaternion().setFromUnitVectors(down,new T.Vector3(...f.rest).normalize()),alpha);f.joint.updateWorldMatrix(true,true);}
   }
  }
 }
 apply({}, {}, 0);group.updateMatrixWorld(true);
 return {group,apply,hasMouth:true,bodyRig:true,handRig:true,bodyCoverage:{arms:4,legs:4,feet:2,pelvis:true,shoulders:2,fingers:{left:15,right:15}},capabilities:{tongue:true,tongueArticulation:true,gaze:true,emotion:true,blink:true,vowels:true},height:2.1,faceCenter:new T.Vector3(0,.65,.19)};
}
