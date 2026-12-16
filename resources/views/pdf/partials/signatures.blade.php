{{-- Signature lines. $preparedBy prints above the first line when known; $lastCaption renames the third. --}}
<table class="signatures">
    <tr>
        <td><div class="line">{{ $preparedBy ?? '' }}&nbsp;</div></td>
        <td><div class="line">&nbsp;</div></td>
        <td><div class="line">&nbsp;</div></td>
    </tr>
    <tr>
        <td class="caption">Prepared by</td>
        <td class="caption">Authorized by</td>
        <td class="caption">{{ $lastCaption ?? 'Received by' }}</td>
    </tr>
</table>
