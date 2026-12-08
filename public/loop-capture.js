// Capture exactly the requested sample interval, on the audio rendering clock.
class LoopCapture extends AudioWorkletProcessor {
 constructor(){super();this.start=-1;this.end=-1;this.port.onmessage=e=>{if(e.data.cancel){this.start=-1;return;}this.start=e.data.start;this.end=e.data.end;this.data=new Float32Array(this.end-this.start);};}
 process(inputs){if(this.start<0)return true;const a=inputs[0]?.[0];if(a){const from=Math.max(currentFrame,this.start),to=Math.min(currentFrame+a.length,this.end);if(to>from)this.data.set(a.subarray(from-currentFrame,to-currentFrame),from-this.start);}if(currentFrame+128>=this.end){this.port.postMessage(this.data,[this.data.buffer]);this.start=-1;}return true;}
}
registerProcessor('loop-capture',LoopCapture);
