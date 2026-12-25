<?php
require_once __DIR__.'/../src/YouTubeImport.php';
$id='dQw4w9WgXcQ';
foreach(['https://www.youtube.com/watch?v='.$id.'&list=abc','https://youtu.be/'.$id,'https://music.youtube.com/watch?v='.$id,'https://youtube.com/shorts/'.$id] as $u)if(youtube_video_id($u)!==$id)throw new RuntimeException('Valid URL rejected');
foreach(['http://youtube.com/watch?v='.$id,'https://youtube.com.evil.example/watch?v='.$id,'https://youtube.com@evil.example/watch?v='.$id,'https://youtube.com/playlist?list=x','https://127.0.0.1/watch?v='.$id,'https://youtube.com/watch?v[]=x'] as $u){try{youtube_video_id($u);throw new RuntimeException('Unsafe URL accepted');}catch(InvalidArgumentException $e){}}
foreach(['mp3','mp4'] as $fmt){$a=youtube_import_args($id,$fmt,'720','/tmp/studio-test');if(end($a)!=='https://www.youtube.com/watch?v='.$id||!in_array('--no-playlist',$a,true)||!in_array('--ignore-config',$a,true))throw new RuntimeException('Unsafe import command');}
echo "YouTube URL and command safety OK\n";
