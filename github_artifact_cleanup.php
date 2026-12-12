<?php
declare(strict_types=1);
// Preview only by default. PHP CLI 8.1+, cURL, GITHUB_TOKEN environment variable.
// The token must have Actions read/write permission on divanpoltava7-jpg/svitlo-control.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
$repo='divanpoltava7-jpg/svitlo-control';
$token=getenv('GITHUB_TOKEN');
if (!$token) { fwrite(STDERR,"Missing GITHUB_TOKEN\n"); exit(1); }
$delete=in_array('--delete',$argv,true);
if ($delete && !in_array('--confirm=DELETE-OLD-ARTIFACTS',$argv,true)) {
    fwrite(STDERR,"Missing --confirm=DELETE-OLD-ARTIFACTS\n"); exit(1);
}
$protectedRuns=[48205601099,48204577676,48226073085,48225982477,48415388566];
$protectedDate='2026-12-09';
function requestGithub(string $method,string $path,string $token): array {
    $ch=curl_init('https://api.github.com'.$path);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,
        CURLOPT_HTTPHEADER=>['Accept: application/vnd.github+json','Authorization: Bearer '.$token,
        'X-GitHub-Api-Version: 2022-11-28','User-Agent: svitlo-cleanup'],CURLOPT_TIMEOUT=>35]);
    $body=curl_exec($ch); $status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);
    $error=curl_error($ch); curl_close($ch);
    if ($body===false || $status<200 || $status>=300)
        throw new RuntimeException("GitHub HTTP $status $error ".substr((string)$body,0,200));
    return $body===''?[]:json_decode($body,true,512,JSON_THROW_ON_ERROR);
}
try {
    $all=[];
    for($page=1;$page<=50;$page++) {
        $batch=requestGithub('GET',"/repos/$repo/actions/artifacts?per_page=100&page=$page",$token)['artifacts']??[];
        array_push($all,...$batch);
        if(count($batch)<100) break;
    }
    usort($all,fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));
    $candidates=[];$protected=[];
    foreach($all as $i=>$a) {
        $run=(int)($a['workflow_run']['id']??0);
        if($i<3 || in_array($run,$protectedRuns,true) || substr($a['created_at'],0,10)===$protectedDate)
            $protected[]=$a;
        else $candidates[]=$a;
    }
    printf("Mode: %s | Total: %d | Protected: %d | Candidates: %d\n",
        $delete?'DELETE':'PREVIEW',count($all),count($protected),count($candidates));
    foreach($candidates as $a)
        printf("%s | ID %s | run %s | %.1f MiB | %s\n",$a['created_at'],$a['id'],
            $a['workflow_run']['id']??'?',($a['size_in_bytes']??0)/1048576,$a['name']);
    if(!$delete) { echo "Preview only. Nothing deleted.\n"; exit(0); }
    foreach($candidates as $a) {
        requestGithub('DELETE',"/repos/$repo/actions/artifacts/".(int)$a['id'],$token);
        echo "Deleted artifact {$a['id']}\n";
    }
} catch(Throwable $e) { fwrite(STDERR,$e->getMessage()."\n"); exit(1); }
