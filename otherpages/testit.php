<!DOCTYPE html>
<html>
<body>
<div style="width:300px;height:200px;border:1px solid black">
Click here
</div>

<script>
document.addEventListener('mousedown', e => {
  console.log('mousedown', 'alt=', e.altKey, 'ctrl=', e.ctrlKey);
});

document.addEventListener('mouseup', e => {
  console.log('mouseup', 'alt=', e.altKey, 'ctrl=', e.ctrlKey);
});

document.addEventListener('click', e => {
  console.log('click', 'alt=', e.altKey, 'ctrl=', e.ctrlKey);
});
</script>
</body>
</html>
